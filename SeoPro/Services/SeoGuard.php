<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

/**
 * Güvenlik freni: yanlışlıkla tüm siteyi noindex yapmayı / robots.txt ile kilitlemeyi önler,
 * staging ortamını otomatik noindex yapar, canlı <head>'i denetler.
 */
final class SeoGuard
{
    /** Yerel/geliştirme ortamı mı? (seopro.force_index=1 ile aşılır.) */
    public static function isStaging(): bool
    {
        if (SeoSettings::bool('force_index')) {
            return false;
        }
        $env = strtolower((string) env('APP_ENV', 'production'));
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;

        return in_array($env, ['local', 'development', 'dev', 'staging', 'testing'], true)
            || $host === 'localhost' || str_starts_with($host, '127.') || str_ends_with($host, '.test') || str_ends_with($host, '.local') || str_ends_with($host, '.localhost');
    }

    /**
     * Kendi alan adımızdaki bir URL'nin <head>'ini çeker ve ayrıştırır (SSRF: yalnız kendi host).
     *
     * @return array<string,mixed> ['ok'=>bool, 'status'=>int, 'title','description','robots','canonical','x_robots','og','twitter','jsonld'=>[types], 'redirects'=>[...], 'error'=>?string]
     */
    public static function liveCheck(string $url): array
    {
        $own = strtolower((string) parse_url(SeoResolver::origin(), PHP_URL_HOST));
        $u = trim($url);
        if ($u === '' || str_starts_with($u, '/')) {
            $u = SeoResolver::origin() . ($u === '' ? core_url('') : $u);
        }
        if (strtolower((string) parse_url($u, PHP_URL_HOST)) !== $own || !preg_match('~^https?://~i', $u)) {
            return ['ok' => false, 'error' => 'host'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'curl'];
        }
        $headers = [];
        $ch = curl_init($u);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_USERAGENT => 'SeoPro-Checker/1.0', CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HEADERFUNCTION => static function ($c, $line) use (&$headers) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $headers[strtolower(trim($k))] = trim($v);
                }

                return strlen($line);
            },
        ]);
        $html = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($html === '' && $status === 0) {
            return ['ok' => false, 'error' => $err ?: 'fetch'];
        }
        $head = self::parseHead($html);
        $head += ['ok' => true, 'status' => $status, 'x_robots' => $headers['x-robots-tag'] ?? '', 'location' => $headers['location'] ?? '', 'url' => $u];

        return $head;
    }

    /** @return array<string,mixed> */
    public static function parseHead(string $html): array
    {
        $g = static function (string $re) use ($html): string {
            return preg_match($re, $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
        };
        $types = [];
        if (preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $mm)) {
            foreach ($mm[1] as $j) {
                $d = json_decode($j, true);
                if (is_array($d)) {
                    $types[] = (string) ($d['@type'] ?? '?');
                }
            }
        }

        return [
            'title' => $g('~<title>(.*?)</title>~is'),
            'description' => $g('~<meta name="description" content="([^"]*)"~i'),
            'robots' => $g('~<meta name="robots" content="([^"]*)"~i'),
            'canonical' => $g('~<link rel="canonical" href="([^"]*)"~i'),
            'og_title' => $g('~<meta property="og:title" content="([^"]*)"~i'),
            'og_image' => $g('~<meta property="og:image" content="([^"]*)"~i'),
            'twitter_card' => $g('~<meta name="twitter:card" content="([^"]*)"~i'),
            'jsonld' => $types,
            'h1_count' => preg_match_all('~<h1[\s>]~i', $html),
        ];
    }

    /** Ana sayfa canlı kontrolü: noindex / canonical başka alan adı gibi felaketleri yakalar. @return list<string> uyarı kodları */
    public static function homepageProblems(): array
    {
        $r = self::liveCheck('/');
        if (!$r['ok']) {
            return [];
        }
        $p = [];
        if (stripos((string) $r['robots'], 'noindex') !== false || stripos((string) $r['x_robots'], 'noindex') !== false) {
            $p[] = 'home_noindex';
        }
        if ($r['canonical'] !== '' && strtolower((string) parse_url((string) $r['canonical'], PHP_URL_HOST)) !== strtolower((string) parse_url(SeoResolver::origin(), PHP_URL_HOST))) {
            $p[] = 'home_canonical_foreign';
        }
        if ((int) $r['status'] >= 400) {
            $p[] = 'home_status_' . $r['status'];
        }

        return $p;
    }

    /** public/robots.txt fiziksel dosyası dinamik robots.txt'i gölgeler. */
    public static function physicalRobots(): bool
    {
        return is_file(rtrim((string) app()?->getBasePath(), '/\\') . '/public/robots.txt');
    }
}
