<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

/**
 * Çözümlenmiş SEO sonucunu <head> HTML'ine çevirir. HTML kaçışı TEK yerde, burada yapılır;
 * JSON-LD JSON_HEX_* ile kodlanır (</script> ile kırılamaz). URL'ler yalnız http(s).
 */
final class SeoHeadRenderer
{
    public static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string,mixed> $r */
    public static function render(array $r): string
    {
        $h = [];
        $h[] = '<title>' . self::e((string) $r['title']) . '</title>';
        if ($r['description'] !== '') {
            $h[] = '<meta name="description" content="' . self::e((string) $r['description']) . '">';
        }
        if (($r['keywords'] ?? '') !== '') {
            $h[] = '<meta name="keywords" content="' . self::e((string) $r['keywords']) . '">';
        }
        $h[] = '<meta name="robots" content="' . self::e((string) $r['robots']) . '">';
        if (!empty($r['canonical']) && self::url($r['canonical'])) {
            $h[] = '<link rel="canonical" href="' . self::e((string) $r['canonical']) . '">';
        }
        foreach (['prev', 'next'] as $rel) {
            if (!empty($r[$rel]) && self::url($r[$rel])) {
                $h[] = '<link rel="' . $rel . '" href="' . self::e((string) $r[$rel]) . '">';
            }
        }
        foreach ((array) ($r['hreflang'] ?? []) as $hl) {
            $h[] = '<link rel="alternate" hreflang="' . self::e((string) $hl['lang']) . '" href="' . self::e((string) $hl['url']) . '">';
        }
        foreach ((array) ($r['verify'] ?? []) as $name => $val) {
            if ($val !== '' && preg_match('/^[A-Za-z0-9_\-]+$/', (string) $val)) {
                $h[] = '<meta name="' . self::e((string) $name) . '" content="' . self::e((string) $val) . '">';
            }
        }
        $og = (array) $r['og'];
        foreach (['type', 'title', 'description', 'url', 'site_name', 'locale'] as $k) {
            if (($og[$k] ?? '') !== '') {
                $h[] = '<meta property="og:' . $k . '" content="' . self::e((string) $og[$k]) . '">';
            }
        }
        if (!empty($og['image']) && self::url($og['image'])) {
            $h[] = '<meta property="og:image" content="' . self::e((string) $og['image']) . '">';
        }
        $tw = (array) $r['twitter'];
        $card = !empty($tw['image']) ? ($tw['card'] ?: 'summary_large_image') : 'summary';
        $h[] = '<meta name="twitter:card" content="' . self::e((string) $card) . '">';
        foreach (['title', 'description', 'site', 'creator'] as $k) {
            if (($tw[$k] ?? '') !== '') {
                $h[] = '<meta name="twitter:' . $k . '" content="' . self::e((string) $tw[$k]) . '">';
            }
        }
        if (!empty($tw['image']) && self::url($tw['image'])) {
            $h[] = '<meta name="twitter:image" content="' . self::e((string) $tw['image']) . '">';
        }
        foreach ((array) ($r['jsonld'] ?? []) as $node) {
            $h[] = '<script type="application/ld+json">' . self::json($node) . '</script>';
        }

        return "  " . implode("\n  ", $h) . "\n";
    }

    public static function json(array $node): string
    {
        return (string) json_encode($node, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    private static function url(string $u): bool
    {
        return (bool) preg_match('~^https?://~i', $u);
    }
}
