<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

/** robots.txt: otomatik kurallar veya özel metin; doğrulama ve bot test aracı. */
final class RobotsService
{
    public const AI_BOTS = ['GPTBot', 'ChatGPT-User', 'CCBot', 'Google-Extended', 'ClaudeBot', 'anthropic-ai', 'PerplexityBot', 'Bytespider', 'Amazonbot'];

    public static function sitemapLine(): string
    {
        return 'Sitemap: ' . SeoResolver::origin() . core_url('sitemap.xml');
    }

    public static function build(): string
    {
        $mode = SeoSettings::get('robots_txt_mode', 'auto');
        if ($mode === 'custom' && trim(SeoSettings::get('robots_txt_custom')) !== '') {
            $txt = rtrim(str_replace("\r", '', SeoSettings::get('robots_txt_custom'))) . "\n";
            if (stripos($txt, 'sitemap:') === false) {
                $txt .= "\n" . self::sitemapLine() . "\n";
            }

            return $txt;
        }
        $b = rtrim((string) core_url(''), '/');
        $admin = (string) env('ADMIN_PATH', 'admin');
        $rules = ['Allow: /', "Disallow: $b/$admin/", "Disallow: $b/login", "Disallow: $b/register", "Disallow: $b/forgot-password",
            "Disallow: $b/conversations/", "Disallow: $b/notifications", "Disallow: $b/profile/", "Disallow: $b/search", "Disallow: $b/api/",
            "Disallow: $b/*?sort=", "Disallow: $b/*?period=", "Disallow: $b/*?sid=", "Disallow: $b/*&sort="];
        $txt = "User-agent: *\n" . implode("\n", $rules) . "\n";
        if (($d = SeoSettings::int('robots_crawl_delay', 0)) > 0) {
            $txt .= "\nUser-agent: bingbot\nCrawl-delay: $d\n\nUser-agent: Yandex\nCrawl-delay: $d\n";
        }
        if (SeoSettings::bool('robots_block_ai')) {
            foreach (self::AI_BOTS as $bot) {
                $txt .= "\nUser-agent: $bot\nDisallow: /\n";
            }
        }

        return $txt . "\n" . self::sitemapLine() . "\n";
    }

    /** @return list<string> uyarı kodları */
    public static function validate(string $txt): array
    {
        $w = [];
        $star = false;
        foreach (preg_split('/\R/', $txt) ?: [] as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');
            if (preg_match('/^user-agent:\s*(.+)$/i', $line, $m)) {
                $star = trim($m[1]) === '*';
            } elseif ($star && preg_match('/^disallow:\s*\/\s*$/i', $line)) {
                $w[] = 'disallow_all';
            } elseif ($star && preg_match('/^disallow:\s*\S*\.(css|js)/i', $line)) {
                $w[] = 'blocks_assets';
            }
        }
        if (stripos($txt, 'sitemap:') === false) {
            $w[] = 'no_sitemap';
        }

        return array_values(array_unique($w));
    }

    /**
     * Basit Google tarzı değerlendirme: en uzun eşleşen kural kazanır, eşitlikte Allow.
     *
     * @return array{allowed:bool, rule:?string}
     */
    public static function test(string $txt, string $path, string $ua = 'Googlebot'): array
    {
        $groups = [];
        $cur = [];
        foreach (preg_split('/\R/', $txt) ?: [] as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');
            if (preg_match('/^user-agent:\s*(.+)$/i', $line, $m)) {
                if ($cur && ($cur['rules'] ?? false)) {
                    $groups[] = $cur;
                    $cur = [];
                }
                $cur['agents'][] = strtolower(trim($m[1]));
                $cur['rules'] ??= [];
            } elseif (preg_match('/^(allow|disallow):\s*(.*)$/i', $line, $m) && $cur) {
                $cur['rules'][] = [strtolower($m[1]), trim($m[2])];
            }
        }
        if ($cur) {
            $groups[] = $cur;
        }
        $uaL = strtolower($ua);
        $rules = null;
        foreach ($groups as $g) {
            foreach ($g['agents'] as $a) {
                if ($a !== '*' && str_contains($uaL, $a)) {
                    $rules = $g['rules'];
                    break 2;
                }
            }
        }
        if ($rules === null) {
            foreach ($groups as $g) {
                if (in_array('*', $g['agents'], true)) {
                    $rules = $g['rules'];
                    break;
                }
            }
        }
        $best = null;
        $bestLen = -1;
        foreach ($rules ?? [] as [$type, $pat]) {
            if ($pat === '') {
                continue;
            }
            $re = '#^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($pat, '#')) . '#';
            if (preg_match($re, $path) && (strlen($pat) > $bestLen || (strlen($pat) === $bestLen && $type === 'allow'))) {
                $best = [$type, $pat];
                $bestLen = strlen($pat);
            }
        }

        return ['allowed' => $best === null || $best[0] === 'allow', 'rule' => $best ? ucfirst($best[0]) . ': ' . $best[1] : null];
    }
}
