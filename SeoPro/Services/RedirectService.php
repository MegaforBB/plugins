<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\SeoPro\Models\SeoRedirect;

/**
 * Yönlendirme kuralları (exact/prefix/regex) + 404 günlüğü. Yalnız 404 yolunda çalışır (sağlıklı sayfalara maliyeti yok).
 * Open redirect koruması: hedef site içi ya da seopro.redirect_allowed_hosts beyaz listesinde olmalı.
 */
final class RedirectService
{
    /** Sitenin kök-göreli yolu (taban dizin çıkarılmış). */
    public static function currentPath(): string
    {
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = rtrim((string) core_url(''), '/');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }

        return SeoRedirect::normalize($path);
    }

    /** Site içi (/…) ya da izinli host'a giden http(s) hedefi döndürür; aksi halde null. */
    public static function safeTarget(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 500 || preg_match('/[\x00-\x1f\s]/', $url)) {
            return null;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//') && !str_contains($url, '\\')) {
            return $url;
        }
        if (!preg_match('~^https?://~i', $url)) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $own = strtolower((string) parse_url(SeoResolver::origin(), PHP_URL_HOST));
        $allowed = array_filter(array_map('trim', explode(',', strtolower(SeoSettings::get('redirect_allowed_hosts')))));

        return ($host === $own || in_array($host, $allowed, true)) ? $url : null;
    }

    public static function send(string $target, int $code): never
    {
        if (!headers_sent()) {
            header('Location: ' . (str_starts_with($target, '/') ? SeoResolver::origin() . $target : $target), true, $code);
        }
        exit;
    }

    /** İlk eşleşen kural: exact → prefix (en uzun) → regex. */
    public static function match(string $path): ?SeoRedirect
    {
        $rules = SeoRedirect::query()->where('is_active', 1)->get();
        if ($rules->isEmpty()) {
            return null;
        }
        $hash = SeoRedirect::hashOf($path);
        foreach ($rules as $r) {
            if ($r->match_type === 'exact' && $r->source_hash === $hash) {
                return $r;
            }
        }
        $best = null;
        foreach ($rules as $r) {
            if ($r->match_type === 'prefix' && str_starts_with($path . '/', rtrim($r->source_path, '/') . '/') && (!$best || strlen($r->source_path) > strlen($best->source_path))) {
                $best = $r;
            }
        }
        if ($best) {
            return $best;
        }
        foreach ($rules as $r) {
            if ($r->match_type === 'regex' && strlen($r->source_path) <= 200 && @preg_match('#' . str_replace('#', '\#', $r->source_path) . '#u', $path) === 1) {
                return $r;
            }
        }

        return null;
    }

    /** Hedef URL'yi (regex yakalamaları ve sorgu koruma dahil) üretir. */
    public static function targetFor(SeoRedirect $r, string $path): string
    {
        $t = (string) $r->target_url;
        if ($r->match_type === 'regex') {
            $t = (string) @preg_replace('#' . str_replace('#', '\#', $r->source_path) . '#u', $t, $path);
        }
        if ($r->preserve_query && ($q = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY)) !== '') {
            $t .= (str_contains($t, '?') ? '&' : '?') . $q;
        }

        return $t;
    }

    /**
     * 404 görünümünde çağrılır. Kural varsa yönlendirir (çıkış), yoksa günlüğe yazar. @return int HTTP durumu (404|410)
     */
    public static function handle404(): int
    {
        $path = self::currentPath();
        try {
            if ($r = self::match($path)) {
                DB::table('seo_redirects')->where('id', $r->id)->update(['hit_count' => DB::raw('hit_count + 1'), 'last_hit_at' => date('Y-m-d H:i:s')]);
                if ((int) $r->code === 410) {
                    return 410;
                }
                if ($t = self::safeTarget(self::targetFor($r, $path))) {
                    self::send($t, in_array((int) $r->code, [301, 302, 307, 308], true) ? (int) $r->code : 301);
                }
            }
            if (SeoSettings::bool('404_log', true)) {
                self::log($path);
            }
        } catch (\Throwable $e) {
            error_log('[seopro 404] ' . $e->getMessage());
        }

        return 404;
    }

    private static function log(string $path): void
    {
        if (preg_match('/\.(css|js|map|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|php|env|txt|xml)$|wp-|\.git|phpmyadmin/i', $path)) {
            return; // tarayıcı/asset gürültüsü
        }
        $ign = SeoSettings::get('404_ignore_regex');
        if ($ign !== '' && strlen($ign) <= 200 && @preg_match('#' . str_replace('#', '\#', $ign) . '#i', $path) === 1) {
            return;
        }
        // Log şişirme (DoS) koruması: IP başına dakikada ≤30 yeni satır.
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!SeoThrottle::allow('seo404.' . md5($ip), 30, 60)) {
            return;
        }
        $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $bot = (int) (bool) preg_match('/bot|crawl|spider|slurp|bing|yandex|baidu/i', $ua);
        $now = date('Y-m-d H:i:s');
        $ref = mb_substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 500) ?: null;
        $p = mb_substr($path, 0, 500);
        DB::statement(
            'INSERT INTO seo_404_log (path, path_hash, referrer, hit_count, bot_hits, first_seen_at, last_seen_at, last_ua, status)
             VALUES (?, ?, ?, 1, ?, ?, ?, ?, \'open\')
             ON DUPLICATE KEY UPDATE hit_count = hit_count + 1, bot_hits = bot_hits + VALUES(bot_hits), last_seen_at = VALUES(last_seen_at), last_ua = VALUES(last_ua),
                referrer = COALESCE(referrer, VALUES(referrer))',
            [$p, md5($p), $ref, $bot, $now, $now, $ua]
        );
    }

    /** Zincir/döngü denetimi: kuralın hedefi başka bir kuralın kaynağı mı? @return string|null uyarı */
    public static function chainWarning(string $source, string $target): ?string
    {
        $src = SeoRedirect::normalize($source);
        $tgt = SeoRedirect::normalize((string) parse_url($target, PHP_URL_PATH));
        if ($src === $tgt) {
            return 'loop';
        }
        $next = SeoRedirect::query()->where('source_hash', SeoRedirect::hashOf($tgt))->where('is_active', 1)->first();
        if ($next) {
            return SeoRedirect::normalize((string) parse_url((string) $next->target_url, PHP_URL_PATH)) === $src ? 'loop' : 'chain';
        }

        return null;
    }
}

/** Küçük sabit-pencere sınırlayıcı (başka eklentiye bağımlı olmamak için eklentiye özel). */
final class SeoThrottle
{
    public static function allow(string $key, int $max, int $window): bool
    {
        $cache = app()?->cache();
        if (!$cache) {
            return true;
        }
        $d = $cache->get('seopro.rl.' . $key) ?? ['n' => 0, 't' => time()];
        if (time() - (int) $d['t'] >= $window) {
            $d = ['n' => 0, 't' => time()];
        }
        $d['n']++;
        $cache->set('seopro.rl.' . $key, $d, $window + 5);

        return (int) $d['n'] <= $max;
    }
}
