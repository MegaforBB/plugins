<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

/**
 * Şablon değişkenleri: {topic_title}, {forum_name}, {excerpt_155}, {sep}, {page_suffix} …
 * Tek geçiş, özyineleme yok: değerler şablon olarak yeniden değerlendirilmez ({ ve } değerlerden çıkarılır) → enjeksiyon yok.
 * Bilinmeyen {x} silinir. Çıktı HAM metindir; HTML kaçışı yalnız SeoHeadRenderer'da yapılır.
 */
final class VariableEngine
{
    /** Panelde değişken çipleri olarak gösterilen beyaz liste. */
    public const NAMES = [
        'site_name', 'site_desc', 'sep', 'page', 'page_n', 'page_total', 'page_suffix',
        'forum_name', 'forum_desc', 'parent_forum', 'category', 'topic_title', 'topic_type', 'topic_replies', 'topic_views',
        'topic_tags', 'author', 'first_poster', 'last_poster', 'date', 'date_modified', 'year', 'excerpt',
        'username', 'user_posts', 'user_joined', 'tag', 'tag_count', 'page_title', 'article_title', 'doc_title', 'doc_section',
        'query', 'total_topics', 'total_posts', 'locale',
    ];

    /**
     * @param array<string, scalar|null> $vars
     */
    public static function render(string $tpl, array $vars, string $sep = ' - ', bool $addPageSuffix = false): string
    {
        $page = (int) ($vars['page_n'] ?? 1);
        $vars['sep'] = $sep;
        $hasSuffix = str_contains($tpl, '{page_suffix}') || str_contains($tpl, '{page}') || str_contains($tpl, '{page_n}');

        $out = preg_replace_callback('/\{([a-z_]+)(?:_(\d{1,3}))?\}/', static function (array $m) use ($vars): string {
            $name = $m[1];
            $limit = isset($m[2]) ? (int) $m[2] : 0;
            // {excerpt_155} → ad=excerpt, sınır=155. Sayıyla biten gerçek değişken adı yok; yine de tam ad önce denenir.
            if (!array_key_exists($name, $vars) && $limit === 0) {
                return '';
            }
            if (!array_key_exists($name, $vars) || ($limit > 0 && !in_array($name, ['excerpt', 'forum_desc', 'topic_title', 'site_desc'], true))) {
                return '';
            }
            // sep ve page_suffix eklentinin kendi ürettiği metindir (kullanıcı verisi değil): boşlukları korunur.
            $v = self::clean((string) ($vars[$name] ?? ''), $name === 'sep' || $name === 'page_suffix');
            if ($limit > 0) {
                $v = self::cut($v, $limit);
            }

            return $v;
        }, $tpl) ?? '';

        if ($addPageSuffix && $page > 1 && !$hasSuffix) {
            $out .= (string) ($vars['page_suffix'] ?? '');
        }

        return self::tidy($out, $sep);
    }

    /** Değeri düz metne indirger; { } çıkarılır (enjeksiyon engeli). */
    public static function clean(string $v, bool $keepAsIs = false): string
    {
        if ($keepAsIs) {
            return $v;
        }
        $v = html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $v = preg_replace('/\[(?:\/?[a-z*]+(?:=[^\]]*)?)\]/i', ' ', $v) ?? $v;   // BBCode
        $v = preg_replace('~https?://\S+~i', ' ', $v) ?? $v;                       // çıplak URL
        $v = str_replace(['{', '}'], '', $v);

        return trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
    }

    /** Kelime sınırında kes, gerekirse … ekle. */
    public static function cut(string $v, int $max): string
    {
        if ($max <= 0 || mb_strlen($v) <= $max) {
            return $v;
        }
        $cut = mb_substr($v, 0, $max);
        $sp = mb_strrpos($cut, ' ');
        if ($sp !== false && $sp > $max * 0.6) {
            $cut = mb_substr($cut, 0, $sp);
        }

        return rtrim($cut, " ,.;:-–—") . '…';
    }

    /** Boş değişkenlerden kalan ardışık / baştaki / sondaki ayraçları ve boşlukları temizler. */
    public static function tidy(string $s, string $sep): string
    {
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        $core = trim($sep);
        if ($core !== '') {
            $q = preg_quote($core, '/');
            $s = preg_replace('/(?:\s*' . $q . '\s*){2,}/u', ' ' . $core . ' ', $s) ?? $s;
            $s = preg_replace('/^\s*' . $q . '\s*|\s*' . $q . '\s*$/u', '', $s) ?? $s;
        }

        return trim($s);
    }
}
