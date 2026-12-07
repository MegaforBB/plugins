<?php

declare(strict_types=1);

namespace Plugins\Showcase\Services;

use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Setting;

/**
 * İndirme geçidi kural motoru. Hem sayfadaki CTA bloğu hem indirme denetleyicisi AYNI sonucu kullanır;
 * indirme her istekte yeniden denetlenir (butonu gizlemek güvenlik değildir).
 *
 * need: ready | owner | login | denied | react | comment | either | purchase | pending_order | unavailable
 */
final class ShowcaseGate
{
    /** @return array{ok:bool, need:string} */
    public static function check(?User $u, Item $item): array
    {
        $isOwner = $u && (int) $u->id === (int) $item->user_id;
        // Henüz yayınlanmış sürümü olmayan öğede yalnız sahip/personel (bekleyen) dosyayı indirebilir.
        if ($item->latest_version_id === null) {
            $any = DB::table('showcase_versions')->where('item_id', $item->id)->exists();

            return ($any && ($isOwner || ShowcaseService::can($u, 'showcase.moderate'))) ? ['ok' => true, 'need' => $isOwner ? 'owner' : 'ready'] : ['ok' => false, 'need' => 'unavailable'];
        }
        if ($isOwner) {
            return ['ok' => true, 'need' => 'owner'];
        }
        if ($item->status !== 'published' || $item->deleted_at !== null) {
            // Yalnız personel inceleme için indirebilir.
            return ShowcaseService::can($u, 'showcase.moderate') ? ['ok' => true, 'need' => 'ready'] : ['ok' => false, 'need' => 'unavailable'];
        }
        if (ShowcaseService::can($u, 'showcase.download_bypass')) {
            return ['ok' => true, 'need' => 'ready'];
        }

        // Fiyat > 0 ise geçit zorunlu olarak "purchase".
        $gate = $item->isPaid() ? 'purchase' : (string) $item->gate;
        if ($gate === 'none') {
            return ['ok' => true, 'need' => 'ready'];
        }
        if ($u === null) {
            return ['ok' => false, 'need' => 'login'];
        }
        if (!ShowcaseService::can($u, 'showcase.download')) {
            return ['ok' => false, 'need' => 'denied'];
        }
        if ($gate === 'login') {
            return ['ok' => true, 'need' => 'ready'];
        }

        if ($gate === 'purchase') {
            $status = DB::table('showcase_orders')->where('item_id', $item->id)->where('buyer_id', $u->id)->value('status');
            if ($status === 'paid') {
                return ['ok' => true, 'need' => 'ready'];
            }

            return ['ok' => false, 'need' => $status === 'pending' ? 'pending_order' : 'purchase'];
        }

        $reacted = DB::table('showcase_reactions')->where('item_id', $item->id)->where('user_id', $u->id)->exists();
        $commented = self::hasQualifyingComment((int) $item->id, (int) $u->id);
        $ok = match ($gate) {
            'react' => $reacted,
            'comment' => $commented,
            'react_or_comment' => $reacted || $commented,
            default => false,
        };
        if ($ok) {
            return ['ok' => true, 'need' => 'ready'];
        }

        return ['ok' => false, 'need' => $gate === 'react_or_comment' ? 'either' : $gate];
    }

    /** Görünür, silinmemiş, en az N karakterlik kök yorum ("güzel" gibi boş yorumla geçişi zorlaştırır). */
    public static function hasQualifyingComment(int $itemId, int $userId): bool
    {
        return DB::table('showcase_reviews')->where('item_id', $itemId)->where('user_id', $userId)
            ->whereNull('parent_id')->whereNull('deleted_at')->where('status', 'visible')
            ->whereRaw('CHAR_LENGTH(body) >= ?', [max(1, Setting::int('comment_min_len', 10))])->exists();
    }
}
