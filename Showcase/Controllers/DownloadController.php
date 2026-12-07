<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Setting;
use Plugins\Showcase\Models\Version;
use Plugins\Showcase\Services\ShowcaseGate;
use Plugins\Showcase\Services\ShowcaseService;

/**
 * Tek indirme noktası. Dosya yolu istemciden gelmez: slug + sürüm id → kayıt → sabit kök + rastgele ad.
 * Geçit HER istekte sunucuda yeniden denetlenir.
 */
class DownloadController extends BaseShowcaseController
{
    public function download(string $slug, string $versionId): void
    {
        $item = Item::query()->where('slug', $slug)->whereNull('deleted_at')->first();
        $v = $item ? Version::query()->where('id', (int) $versionId)->where('item_id', $item->id)->first() : null;
        if (!$item || !$v) {
            $this->notFound();
        }
        $me = $this->me();
        $manage = $this->canManage($me, $item);
        if ($v->status !== 'published' && !$manage) {
            $this->notFound();
        }

        $gate = ShowcaseGate::check($me, $item);
        if (!$gate['ok']) {
            $this->flash('error', lang('showcase.gate_' . $gate['need']));
            $this->redirect($gate['need'] === 'login'
                ? core_url('login') . '?return=' . rawurlencode(core_url('vitrin/' . $item->slug))
                : $this->itemUrl($item) . '#indir');
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!ShowcaseService::throttle('dl.' . ($me ? 'u' . $me->id : 'ip' . $ip), Setting::int('download_per_min', 10), 60)) {
            http_response_code(429);
            exit('429');
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $ipHash = hash('sha256', $ip . '|' . (string) env('APP_KEY', 'megaforbb'));
        $isOwner = $me && (int) $me->id === (int) $item->user_id;
        $count = function () use ($me, $item, $v, $ipHash, $isOwner): void {
            // Kayıt + tekil sayaç (aynı kullanıcı/IP için 24 saatte bir). Sahibin indirmesi sayılmaz.
            if ($isOwner) {
                return;
            }
            $since = date('Y-m-d H:i:s', time() - 86400);
            $recent = DB::table('showcase_downloads')->where('version_id', $v->id)->where('created_at', '>=', $since)
                ->where(fn ($q) => $me ? $q->where('user_id', $me->id) : $q->whereNull('user_id')->where('ip_hash', $ipHash))->exists();
            DB::table('showcase_downloads')->insert([
                'item_id' => $item->id, 'version_id' => $v->id, 'user_id' => $me?->id, 'ip_hash' => $ipHash, 'created_at' => date('Y-m-d H:i:s'),
            ]);
            if (!$recent) {
                DB::table('showcase_versions')->where('id', $v->id)->increment('download_count');
                DB::table('showcase_items')->where('id', $item->id)->increment('download_count');
            }
        };

        // Sürüm harici bir indirme bağlantısı taşıyorsa (dosya yoksa) geçit geçildikten sonra oraya yönlendirilir.
        $stored = (string) $v->file_stored;
        $ext = ShowcaseService::safeUrl((string) ($v->download_url ?? ''));
        if ($stored === '' && $ext !== '') {
            $count();
            header('Location: ' . $ext, true, 302);
            exit;
        }
        $root = realpath(ShowcaseService::filesDir());
        $full = $root ? realpath($root . DIRECTORY_SEPARATOR . $stored) : false;
        if (!preg_match('/^sc_[a-f0-9]{32}\.bin$/', $stored) || $full === false || !str_starts_with($full, $root) || !is_file($full)) {
            $this->flash('error', lang('showcase.gate_unavailable'));
            $this->redirect($this->itemUrl($item));
        }

        $count();

        $name = preg_replace('/[^\w.-]/', '_', $item->slug . '-' . $v->version) . '.zip';
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        @set_time_limit(0);
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($full));
        header('Cache-Control: private, no-store');
        readfile($full);
        exit;
    }
}
