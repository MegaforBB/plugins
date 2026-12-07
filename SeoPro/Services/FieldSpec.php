<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

use Plugins\SeoPro\Models\SeoContentMeta;
use Plugins\SeoPro\Models\SeoForumMeta;

/**
 * Forum/kategori ve içerik SEO formlarının tek kaynağı: sekmeler → alanlar (tür, seçenekler).
 * Form şablonu, kayıt doğrulaması ve CSV bu tanımları kullanır. Etiket anahtarı: seopro.f_<ad>, yardım: seopro.h_<ad>.
 * Tür: text, textarea, html, url, json, tri (devral/evet/hayır), int, dec, sel, hreflang
 */
final class FieldSpec
{
    private const FREQ = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

    /** @return array<string, list<array<string,mixed>>> sekme => alanlar */
    public static function forumTabs(string $targetType = 'forum'): array
    {
        $tabs = [
            'basic' => [
                ['n' => 'title_tpl', 't' => 'text', 'max' => 255, 'vars' => true], ['n' => 'meta_desc', 't' => 'textarea', 'max' => 500, 'vars' => true],
                ['n' => 'keywords', 't' => 'text', 'max' => 500], ['n' => 'h1', 't' => 'text', 'max' => 255, 'vars' => true],
                ['n' => 'breadcrumb_name', 't' => 'text', 'max' => 120],
                ['n' => 'intro_html', 't' => 'html'], ['n' => 'intro_position', 't' => 'sel', 'o' => ['above_list', 'below_list', 'above_h1']],
                ['n' => 'outro_html', 't' => 'html'],
            ],
            'robots' => [
                ['n' => 'robots_index', 't' => 'tri', 'labels' => ['index', 'noindex']], ['n' => 'robots_follow', 't' => 'tri', 'labels' => ['follow', 'nofollow']],
                ['n' => 'robots_noarchive', 't' => 'tri'], ['n' => 'robots_nosnippet', 't' => 'tri'], ['n' => 'robots_noimageindex', 't' => 'tri'],
                ['n' => 'robots_max_snippet', 't' => 'int'], ['n' => 'robots_max_image', 't' => 'sel', 'o' => ['none', 'standard', 'large']],
                ['n' => 'robots_max_video', 't' => 'int'], ['n' => 'robots_extra', 't' => 'text', 'max' => 120],
                ['n' => 'noindex_paginated', 't' => 'tri'], ['n' => 'noindex_empty', 't' => 'tri'],
                ['n' => 'noindex_topics', 't' => 'tri', 'labels' => ['yes', 'no']], ['n' => 'noindex_topics_min_replies', 't' => 'int'],
            ],
            'canonical' => [
                ['n' => 'canonical_mode', 't' => 'sel', 'o' => ['self', 'first_page', 'custom']], ['n' => 'canonical_url', 't' => 'url', 'max' => 500],
                ['n' => 'redirect_url', 't' => 'url', 'max' => 500], ['n' => 'redirect_code', 't' => 'sel', 'o' => ['301', '302', '307', '308', '410']],
            ],
            'social' => [
                ['n' => 'og_title', 't' => 'text', 'max' => 255, 'vars' => true], ['n' => 'og_desc', 't' => 'textarea', 'max' => 300, 'vars' => true],
                ['n' => 'og_image', 't' => 'url', 'max' => 500], ['n' => 'og_type', 't' => 'sel', 'o' => ['website', 'article', 'profile']],
                ['n' => 'tw_card', 't' => 'sel', 'o' => ['summary', 'summary_large_image']], ['n' => 'tw_title', 't' => 'text', 'max' => 255],
                ['n' => 'tw_desc', 't' => 'textarea', 'max' => 300], ['n' => 'tw_image', 't' => 'url', 'max' => 500],
                ['n' => 'tw_site', 't' => 'text', 'max' => 40], ['n' => 'tw_creator', 't' => 'text', 'max' => 40],
            ],
            'schema' => [
                ['n' => 'schema_type', 't' => 'sel', 'o' => ['auto', 'CollectionPage', 'WebPage', 'None']], ['n' => 'schema_extra', 't' => 'json'],
                ['n' => 'topic_schema_type', 't' => 'sel', 'o' => ['auto', 'DiscussionForumPosting', 'QAPage', 'Article', 'None']],
            ],
            'sitemap' => [
                ['n' => 'sitemap_include', 't' => 'tri', 'labels' => ['include', 'exclude']], ['n' => 'sitemap_priority', 't' => 'dec'],
                ['n' => 'sitemap_changefreq', 't' => 'sel', 'o' => self::FREQ],
                ['n' => 'sitemap_topics_include', 't' => 'tri', 'labels' => ['include', 'exclude']], ['n' => 'sitemap_topics_priority', 't' => 'dec'],
                ['n' => 'sitemap_topics_changefreq', 't' => 'sel', 'o' => self::FREQ],
            ],
            'topics' => [
                ['n' => 'topic_title_tpl', 't' => 'text', 'max' => 255, 'vars' => true], ['n' => 'topic_desc_tpl', 't' => 'textarea', 'max' => 500, 'vars' => true],
                ['n' => 'topic_og_title_tpl', 't' => 'text', 'max' => 255, 'vars' => true], ['n' => 'topic_og_image', 't' => 'url', 'max' => 500],
            ],
            'lang' => [['n' => 'hreflang', 't' => 'hreflang']],
            'notes' => [['n' => 'notes', 't' => 'text', 'max' => 255]],
        ];
        if ($targetType === 'doc_section') {
            $tabs['topics'] = array_values(array_filter($tabs['topics'], fn ($f) => $f['n'] !== 'topic_og_title_tpl'));
        }
        // Yardım metni (seopro.h_<ad>) olan alanlar: şablon yalnız bunlar için çeviri çağırır (eksik-çeviri günlüğünü şişirmez).
        $help = ['title_tpl', 'meta_desc', 'keywords', 'h1', 'breadcrumb_name', 'intro_html', 'outro_html', 'robots_extra', 'noindex_topics', 'noindex_topics_min_replies',
            'canonical_mode', 'canonical_url', 'redirect_url', 'schema_extra', 'topic_title_tpl', 'topic_desc_tpl', 'topic_og_image', 'hreflang', 'faq_json'];
        foreach ($tabs as $tn => $fields) {
            foreach ($fields as $i => $f) {
                if (in_array($f['n'], $help, true)) {
                    $tabs[$tn][$i]['h'] = 1;
                }
            }
        }

        return $tabs;
    }

    /** İçerik (tek konu/makale/sayfa/etiket/üye/statik) formu: yalnız kendi sayfa alanları + SSS. */
    public static function contentTabs(): array
    {
        $keep = ['title_tpl', 'meta_desc', 'keywords', 'h1', 'breadcrumb_name', 'robots_index', 'robots_follow', 'robots_noarchive', 'robots_nosnippet', 'robots_noimageindex',
            'robots_max_snippet', 'robots_max_image', 'robots_extra', 'noindex_paginated', 'canonical_mode', 'canonical_url', 'redirect_url', 'redirect_code',
            'og_title', 'og_desc', 'og_image', 'og_type', 'tw_card', 'tw_title', 'tw_desc', 'tw_image', 'schema_type', 'schema_extra', 'sitemap_include', 'sitemap_priority', 'sitemap_changefreq', 'hreflang'];
        $out = [];
        foreach (self::forumTabs() as $tab => $fields) {
            $f = array_values(array_filter($fields, fn ($x) => in_array($x['n'], $keep, true)));
            if ($f) {
                $out[$tab] = $f;
            }
        }
        $out['faq'] = [['n' => 'faq_json', 't' => 'json', 'h' => 1]];

        return $out;
    }

    /**
     * Gönderilen formu doğrulayıp satır verisine çevirir.
     *
     * @param list<array<string,mixed>> $fields
     * @return array{0: array<string,mixed>, 1: list<string>} [veri, hata kodları]
     */
    public static function collect(array $tabs, array $post): array
    {
        $data = [];
        $err = [];
        foreach ($tabs as $fields) {
            foreach ($fields as $f) {
                $n = $f['n'];
                $raw = $post[$n] ?? '';
                $raw = is_array($raw) ? '' : trim((string) $raw);
                if ($raw === '') {
                    $data[$n] = null; // devral
                    continue;
                }
                switch ($f['t']) {
                    case 'tri':
                        $data[$n] = $raw === '1' ? 1 : ($raw === '0' ? 0 : null);
                        break;
                    case 'int':
                        $data[$n] = (int) $raw;
                        break;
                    case 'dec':
                        $v = (float) str_replace(',', '.', $raw);
                        $data[$n] = ($v >= 0 && $v <= 1) ? round($v, 1) : null;
                        if ($data[$n] === null) {
                            $err[] = 'range:' . $n;
                        }
                        break;
                    case 'sel':
                        if (!in_array($raw, array_map('strval', $f['o']), true)) {
                            $err[] = 'option:' . $n;
                            $data[$n] = null;
                        } else {
                            $data[$n] = $n === 'redirect_code' ? (int) $raw : $raw;
                        }
                        break;
                    case 'url':
                        if (!RedirectService::safeTarget($raw) && !preg_match('~^https?://[^\s]+$~i', $raw)) {
                            $err[] = 'url:' . $n;
                            $data[$n] = null;
                        } else {
                            $data[$n] = mb_substr($raw, 0, (int) ($f['max'] ?? 500));
                        }
                        break;
                    case 'json':
                        if ($n === 'faq_json') {
                            $d = json_decode($raw, true);
                            if (!is_array($d)) {
                                $err[] = 'json:' . $n;
                                $data[$n] = null;
                            } else {
                                $data[$n] = json_encode(array_values($d), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                            }
                        } elseif (($e = SchemaBuilder::validateExtra($raw)) !== null) {
                            $err[] = $e . ':' . $n;
                            $data[$n] = null;
                        } else {
                            $data[$n] = json_encode(json_decode($raw, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        }
                        break;
                    case 'html':
                        $data[$n] = SeoResolver::safeHtml($raw);
                        break;
                    case 'hreflang':
                        $map = [];
                        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
                            if (preg_match('/^\s*(x-default|[a-z]{2}(?:-[A-Za-z]{2})?)\s*[=\s]\s*(https?:\/\/\S+)\s*$/', $line, $m)) {
                                $map[$m[1]] = $m[2];
                            } elseif (trim($line) !== '') {
                                $err[] = 'hreflang:' . $n;
                            }
                        }
                        $data[$n] = $map ? json_encode($map, JSON_UNESCAPED_SLASHES) : null;
                        break;
                    default: // text, textarea
                        $v = mb_substr($raw, 0, (int) ($f['max'] ?? 500));
                        if ($n === 'robots_extra') {
                            $v = preg_replace('/[^a-z0-9:_ ,\/-]/i', '', $v) ?? '';
                        }
                        $data[$n] = $v;
                }
            }
        }

        return [$data, $err];
    }

    /** Ana sütun listesi (modeller için). */
    public static function forumColumns(): array
    {
        return SeoForumMeta::allFields();
    }

    public static function contentColumns(): array
    {
        return SeoContentMeta::allFields();
    }
}
