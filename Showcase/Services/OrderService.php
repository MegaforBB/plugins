<?php

declare(strict_types=1);

namespace Plugins\Showcase\Services;

use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Order;
use Plugins\Showcase\Models\Setting;

/**
 * Para yolu. Çekirdekte ödeme geçidi yoktur: üç mod var.
 *  points   : forum puanıyla anında, tek transaction (tam otomatik)
 *  manual   : alıcı dekont notuyla sipariş açar, SATICI/yönetici onaylar (para platformdan geçmez)
 *  external : satıcının harici satış bağlantısı; alıcı "satın aldım" diyerek manual akışa düşer
 * Tutarlar tamsayı; çift satın alma UNIQUE(item_id,buyer_id) ile veritabanı seviyesinde engellenir.
 */
final class OrderService
{
    /** @return array{ok:bool, error?:string} */
    public static function buyWithPoints(User $buyer, Item $item): array
    {
        if (Setting::get('points_enabled', '1') !== '1' || $item->purchase_mode !== 'points' || !$item->isPaid() || $item->currency !== 'POINTS') {
            return ['ok' => false, 'error' => 'mode'];
        }
        if ((int) $buyer->id === (int) $item->user_id) {
            return ['ok' => false, 'error' => 'self'];
        }
        $price = (int) $item->price_cents;
        $bps = max(0, min(10000, Setting::int('commission_bps', 0)));
        $commission = intdiv($price * $bps, 10000);

        try {
            return DB::connection()->transaction(function () use ($buyer, $item, $price, $commission): array {
                // Deadlock'u önlemek için kullanıcı satırları id sırasıyla kilitlenir.
                $ids = [(int) $buyer->id, (int) $item->user_id];
                sort($ids);
                foreach ($ids as $id) {
                    DB::table('users')->where('id', $id)->lockForUpdate()->value('id');
                }
                $existing = DB::table('showcase_orders')->where('item_id', $item->id)->where('buyer_id', $buyer->id)->lockForUpdate()->first();
                if ($existing && $existing->status === 'paid') {
                    return ['ok' => true, 'error' => 'owned'];
                }
                // Koşullu düşüm: yetersiz bakiye / yarış durumunda 0 satır etkilenir.
                $debited = DB::table('users')->where('id', $buyer->id)->where('reward_points', '>=', $price)->decrement('reward_points', $price);
                if ($debited !== 1) {
                    return ['ok' => false, 'error' => 'funds'];
                }
                DB::table('users')->where('id', $item->user_id)->increment('reward_points', $price - $commission);
                $row = [
                    'item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->user_id, 'mode' => 'points',
                    'price_cents' => $price, 'currency' => 'POINTS', 'commission_cents' => $commission,
                    'seller_earn_cents' => $price - $commission, 'status' => 'paid', 'confirmed_at' => self::now(),
                ];
                if ($existing) { // iade/iptal sonrası yeniden satın alma: aynı satır
                    DB::table('showcase_orders')->where('id', $existing->id)->update($row + ['updated_at' => self::now()]);
                } else {
                    DB::table('showcase_orders')->insert($row + ['created_at' => self::now(), 'updated_at' => self::now()]);
                }

                return ['ok' => true];
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'db'];
        }
    }

    /** manual / external: bekleyen sipariş. */
    public static function requestOrder(User $buyer, Item $item, string $note): array
    {
        $mode = $item->purchase_mode === 'external' ? 'external' : 'manual';
        if ((int) $buyer->id === (int) $item->user_id || !$item->isPaid() || !in_array($item->purchase_mode, ['manual', 'external'], true)) {
            return ['ok' => false, 'error' => 'mode'];
        }
        $row = DB::table('showcase_orders')->where('item_id', $item->id)->where('buyer_id', $buyer->id)->first();
        if ($row && in_array($row->status, ['paid', 'pending'], true)) {
            return ['ok' => true, 'error' => 'exists'];
        }
        $data = [
            'seller_id' => $item->user_id, 'mode' => $mode, 'price_cents' => (int) $item->price_cents, 'currency' => $item->currency,
            'commission_cents' => 0, 'seller_earn_cents' => (int) $item->price_cents, 'status' => 'pending',
            'buyer_note' => mb_substr(trim($note), 0, 500), 'confirmed_by' => null, 'confirmed_at' => null, 'updated_at' => self::now(),
        ];
        try {
            if ($row) {
                DB::table('showcase_orders')->where('id', $row->id)->update($data);
            } else {
                DB::table('showcase_orders')->insert($data + ['item_id' => $item->id, 'buyer_id' => $buyer->id, 'created_at' => self::now()]);
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'db'];
        }

        return ['ok' => true];
    }

    /** Satıcı/yönetici onayı. WHERE status='pending' + rowCount: çift onay olmaz. */
    public static function decide(Order $order, User $actor, bool $approve): bool
    {
        $n = DB::table('showcase_orders')->where('id', $order->id)->where('status', 'pending')->update([
            'status' => $approve ? 'paid' : 'rejected', 'confirmed_by' => $actor->id, 'confirmed_at' => self::now(), 'updated_at' => self::now(),
        ]);

        return $n === 1;
    }

    /** İade (yalnız points modunda puan hareketi yapar; diğer modlarda yalnız kaydı kapatır). */
    public static function refund(Order $order): bool
    {
        try {
            return DB::connection()->transaction(function () use ($order): bool {
                $n = DB::table('showcase_orders')->where('id', $order->id)->where('status', 'paid')->update(['status' => 'refunded', 'updated_at' => self::now()]);
                if ($n !== 1) {
                    return false;
                }
                if ($order->mode === 'points') {
                    DB::table('users')->where('id', $order->buyer_id)->increment('reward_points', (int) $order->price_cents);
                    $earn = (int) $order->seller_earn_cents;
                    // Satıcı bakiyesi yetmezse 0'a kadar geri alınır (negatif borç tutulmaz).
                    DB::table('users')->where('id', $order->seller_id)->update(['reward_points' => DB::raw("GREATEST(CAST(reward_points AS SIGNED) - $earn, 0)")]);
                }

                return true;
            });
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
