<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\SeoPro\Models\SeoForumMeta;

/**
 * Sitemap indeksi + tür başına (forum, konu, makale, döküman, profil, sayfa) dosyalar.
 * Gerçek lastmod, dosya başına URL sınırı, gzip, dosya önbelleği. Dışlama kaynağı: forum/kategori satırları,
 * içerik satırları, forums.indexing_mode ve noindex kuralları (noindex olan sitemap'e girmez).
 */
final class SitemapService
{
    public const PART_RE = '/^(forums|articles|docs|profiles|pages|topics-\d+)$/';

    public static function dir(): string
    {
        $d = rtrim((string) app()?->getBasePath(), '/\\') . '/Content/storage/cache/seopro';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }

        return $d;
    }

    public static function flush(): void
    {
        foreach (glob(self::dir() . '/sitemap*.xml') ?: [] as $f) {
            @unlink($f);
        }
    }

    private static function types(): array
    {
        return array_filter(array_map('trim', explode(',', SeoSettings::get('sitemap.types', 'forums,topics,articles,docs,profiles,pages'))));
    }

    private static function perFile(): int
    {
        return max(500, min(50000, SeoSettings::int('sitemap.per_file', 10000)));
    }

    private static function topicQuery()
    {
        return DB::table('topics')->where('status', \App\Models\Topic::STATUS_PUBLISHED)->where('is_private', 0)->whereNull('deleted_at')
            ->whereRaw("COALESCE(type,'topic') <> 'article'");
    }

    // ---------------------------------------------------------------- önbellekli sunum

    public static function get(string $name): ?string
    {
        if (!SeoSettings::bool('sitemap.enabled', true)) {
            return null;
        }
        if ($name !== 'index' && !preg_match(self::PART_RE, $name)) {
            return null;
        }
        $file = self::dir() . '/sitemap-' . $name . '.xml';
        $ttl = max(60, SeoSettings::int('sitemap.ttl', 3600));
        if (is_file($file) && time() - (int) filemtime($file) < $ttl && filesize($file) > 0) {
            return (string) file_get_contents($file);
        }
        $xml = $name === 'index' ? self::buildIndex() : self::buildPart($name);
        if ($xml !== null) {
            $tmp = $file . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $xml) !== false) {
                @rename($tmp, $file);
            }
        }

        return $xml;
    }

    // ---------------------------------------------------------------- indeks

    private static function buildIndex(): string
    {
        $o = SeoResolver::origin();
        $types = self::types();
        $locs = [];
        $now = date('c');
        if (in_array('forums', $types, true)) {
            $locs[] = ['sitemap-forums.xml', (string) DB::table('forums')->max('updated_at') ?: $now];
        }
        if (in_array('topics', $types, true)) {
            $total = (int) self::topicQuery()->count();
            $n = max(1, (int) ceil($total / self::perFile()));
            $last = (string) self::topicQuery()->max('updated_at') ?: $now;
            for ($i = 1; $i <= $n; $i++) {
                $locs[] = ['sitemap-topics-' . $i . '.xml', $last];
            }
        }
        if (in_array('articles', $types, true)) {
            $locs[] = ['sitemap-articles.xml', (string) DB::table('topics')->where('type', 'article')->max('updated_at') ?: $now];
        }
        if (in_array('docs', $types, true) && \App\Models\Setting::getValue('documentation_enabled', '0') === '1') {
            $locs[] = ['sitemap-docs.xml', $now];
        }
        if (in_array('profiles', $types, true)) {
            $locs[] = ['sitemap-profiles.xml', $now];
        }
        if (in_array('pages', $types, true)) {
            $locs[] = ['sitemap-pages.xml', (string) DB::table('pages')->max('updated_at') ?: $now];
        }
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($locs as [$f, $lm]) {
            $x .= '  <sitemap><loc>' . self::x($o . core_url($f)) . '</loc><lastmod>' . self::date($lm) . '</lastmod></sitemap>' . "\n";
        }

        return $x . '</sitemapindex>' . "\n";
    }

    // ---------------------------------------------------------------- parçalar

    private static function buildPart(string $name): ?string
    {
        $urls = match (true) {
            $name === 'forums' => self::forums(),
            str_starts_with($name, 'topics-') => self::topics((int) substr($name, 7)),
            $name === 'articles' => self::articles(),
            $name === 'docs' => self::docs(),
            $name === 'profiles' => self::profiles(),
            $name === 'pages' => self::pages(),
            default => null,
        };
        if ($urls === null) {
            return null;
        }
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $x .= '  <url><loc>' . self::x($u['loc']) . '</loc><lastmod>' . self::date($u['lastmod'] ?? null) . '</lastmod><changefreq>' . self::x($u['changefreq']) . '</changefreq><priority>' . self::x((string) $u['priority']) . '</priority></url>' . "\n";
        }

        return $x . '</urlset>' . "\n";
    }

    /** @return array{forums:array<int,object>, meta:array<string,object>} */
    private static function maps(): array
    {
        $forums = [];
        foreach (DB::table('forums')->get(['id', 'category_id', 'parent_id', 'slug', 'indexing_mode', 'updated_at', 'last_post_at']) as $f) {
            $forums[(int) $f->id] = $f;
        }
        $meta = [];
        foreach (SeoForumMeta::query()->where('is_enabled', 1)->whereIn('target_type', ['forum', 'category', 'article_category'])->get() as $m) {
            $meta[($m->target_type === 'article_category' ? 'category' : $m->target_type) . ':' . $m->target_id] = $m;
        }

        return ['forums' => $forums, 'meta' => $meta];
    }

    /** Zincir değeri: forum satırı → üst forum → kategori. Sayfa alanları üstten yalnız inherit_children=1 ise. */
    private static function val(array $maps, int $fid, string $field): mixed
    {
        $topicFamily = in_array($field, SeoForumMeta::TOPIC_FIELDS, true);
        $f = $maps['forums'][$fid] ?? null;
        if (!$f) {
            return null;
        }
        $levels = [['forum:' . $fid, true]];
        if ($f->parent_id) {
            $p = $maps['forums'][(int) $f->parent_id] ?? null;
            $levels[] = ['forum:' . $f->parent_id, false];
            $cat = $p->category_id ?? $f->category_id;
        } else {
            $cat = $f->category_id;
        }
        $levels[] = ['category:' . $cat, false];
        foreach ($levels as [$key, $own]) {
            $m = $maps['meta'][$key] ?? null;
            if (!$m || (!$topicFamily && !$own && empty($m->inherit_children))) {
                continue;
            }
            $v = $m->{$field};
            if ($v !== null && $v !== '') {
                return $v;
            }
        }

        return null;
    }

    private static function defaults(string $type): array
    {
        return [
            'priority' => SeoSettings::get('sitemap.default_priority.' . $type, ['forums' => '0.8', 'topics' => '0.6', 'articles' => '0.7', 'docs' => '0.6', 'profiles' => '0.3', 'pages' => '0.5'][$type] ?? '0.5'),
            'changefreq' => SeoSettings::get('sitemap.default_changefreq.' . $type, ['forums' => 'daily', 'topics' => 'weekly', 'articles' => 'weekly', 'docs' => 'weekly', 'profiles' => 'monthly', 'pages' => 'monthly'][$type] ?? 'weekly'),
        ];
    }

    private static function forums(): array
    {
        $maps = self::maps();
        $d = self::defaults('forums');
        $excludeNoindex = SeoSettings::bool('sitemap.exclude_noindex', true);
        $o = SeoResolver::origin();
        $urls = [[
            'loc' => $o . core_url(''), 'lastmod' => date('c'), 'changefreq' => 'daily', 'priority' => '1.0',
        ]];
        foreach ($maps['forums'] as $id => $f) {
            $inc = self::val($maps, $id, 'sitemap_include');
            if ($inc !== null && (int) $inc === 0) {
                continue;
            }
            $ri = self::val($maps, $id, 'robots_index');
            $noidx = ($ri !== null && (int) $ri === 0) || ($ri === null && (int) $f->indexing_mode === 0 && self::val($maps, $id, 'noindex_topics') === null);
            if ($inc === null && $excludeNoindex && $noidx) {
                continue;
            }
            if (self::val($maps, $id, 'redirect_url')) {
                continue;
            }
            $parentSlug = $f->parent_id ? ($maps['forums'][(int) $f->parent_id]->slug ?? null) : null;
            $urls[] = [
                'loc' => $o . core_url('forum/' . ($parentSlug ? $parentSlug . '/' : '') . $f->slug),
                'lastmod' => $f->last_post_at ?: $f->updated_at,
                'changefreq' => (string) (self::val($maps, $id, 'sitemap_changefreq') ?? $d['changefreq']),
                'priority' => number_format((float) (self::val($maps, $id, 'sitemap_priority') ?? $d['priority']), 1),
            ];
        }

        return $urls;
    }

    private static function contentExcluded(string $type): array
    {
        return DB::table('seo_content_meta')->where('content_type', $type)->where('is_enabled', 1)
            ->where(fn ($q) => $q->where('sitemap_include', 0)->orWhere('robots_index', 0))->pluck('ckey')->flip()->all();
    }

    private static function topics(int $n): array
    {
        $maps = self::maps();
        $d = self::defaults('topics');
        $excludeNoindex = SeoSettings::bool('sitemap.exclude_noindex', true);
        $globalMin = SeoSettings::int('sitemap.topics_min_replies', 0);
        $skip = self::contentExcluded('topic');
        $svc = new \App\Services\TopicUrlService();
        $o = SeoResolver::origin();
        $urls = [];
        $rows = self::topicQuery()->orderBy('id')->offset(($n - 1) * self::perFile())->limit(self::perFile())
            ->get(['id', 'forum_id', 'slug', 'url_key', 'reply_count', 'updated_at', 'last_post_at']);
        foreach ($rows as $t) {
            $fid = (int) $t->forum_id;
            if (isset($skip[(string) $t->id])) {
                continue;
            }
            $inc = self::val($maps, $fid, 'sitemap_topics_include');
            if ($inc !== null && (int) $inc === 0) {
                continue;
            }
            if ($excludeNoindex && $inc === null) {
                $noidx = self::val($maps, $fid, 'noindex_topics');
                $f = $maps['forums'][$fid] ?? null;
                if (($noidx !== null && (int) $noidx === 1) || ($noidx === null && $f && (int) $f->indexing_mode === 0)) {
                    continue;
                }
            }
            $min = self::val($maps, $fid, 'noindex_topics_min_replies');
            if ((int) $t->reply_count < max((int) ($min ?? 0), $globalMin)) {
                continue;
            }
            $urls[] = [
                'loc' => $o . core_url('topic/' . $svc->pathForTopic($t)),
                'lastmod' => $t->last_post_at ?: $t->updated_at,
                'changefreq' => (string) (self::val($maps, $fid, 'sitemap_topics_changefreq') ?? $d['changefreq']),
                'priority' => number_format((float) (self::val($maps, $fid, 'sitemap_topics_priority') ?? $d['priority']), 1),
            ];
        }

        return $urls;
    }

    private static function articles(): array
    {
        $d = self::defaults('articles');
        $skip = self::contentExcluded('article');
        $o = SeoResolver::origin();
        $urls = [];
        $q = DB::table('topics')->where('status', \App\Models\Topic::STATUS_PUBLISHED)->where('is_private', 0)->whereNull('deleted_at')->where('type', 'article');
        foreach ($q->orderBy('id')->limit(self::perFile())->get(['id', 'updated_at', 'last_post_at']) as $t) {
            if (isset($skip[(string) $t->id])) {
                continue;
            }
            $path = function_exists('article_url_path_by_id') ? article_url_path_by_id((int) $t->id) : 'article/' . (int) $t->id;
            $urls[] = ['loc' => $o . core_url($path), 'lastmod' => $t->last_post_at ?: $t->updated_at, 'changefreq' => $d['changefreq'], 'priority' => number_format((float) $d['priority'], 1)];
        }

        return $urls;
    }

    private static function docs(): array
    {
        if (\App\Models\Setting::getValue('documentation_enabled', '0') !== '1' || !class_exists(\Modules\Docs\Models\DocPage::class)) {
            return [];
        }
        $d = self::defaults('docs');
        $o = SeoResolver::origin();
        $urls = [['loc' => $o . core_url('documentation'), 'lastmod' => date('c'), 'changefreq' => $d['changefreq'], 'priority' => number_format((float) $d['priority'], 1)]];
        foreach (\Modules\Docs\Models\DocPage::with('section')->orderBy('section_id')->orderBy('sort_order')->limit(self::perFile())->get() as $p) {
            $path = $p->section ? $p->section->getPathString() . '/' . $p->slug : $p->slug;
            $urls[] = ['loc' => $o . core_url('documentation/' . $path), 'lastmod' => $p->updated_at, 'changefreq' => $d['changefreq'], 'priority' => number_format((float) $d['priority'], 1)];
        }

        return $urls;
    }

    private static function profiles(): array
    {
        $d = self::defaults('profiles');
        $min = SeoSettings::int('sitemap.profile_min_posts', 5);
        $skip = self::contentExcluded('user');
        $o = SeoResolver::origin();
        $urls = [];
        $q = DB::table('users')->where('is_banned', 0)->whereNull('closed_at')->where('message_count', '>=', max(0, $min))->orderByDesc('message_count');
        foreach ($q->limit(self::perFile())->get(['id', 'username', 'url_key', 'updated_at', 'last_activity_at']) as $u) {
            if (isset($skip[(string) $u->id])) {
                continue;
            }
            $urls[] = ['loc' => $o . core_url('member/' . (function_exists('member_url_path') ? member_url_path($u) : rawurlencode($u->username))), 'lastmod' => $u->last_activity_at ?: $u->updated_at, 'changefreq' => $d['changefreq'], 'priority' => number_format((float) $d['priority'], 1)];
        }

        return $urls;
    }

    private static function pages(): array
    {
        $d = self::defaults('pages');
        $skip = self::contentExcluded('page');
        $o = SeoResolver::origin();
        $urls = [];
        foreach (DB::table('pages')->where('is_active', 1)->get(['id', 'slug', 'updated_at']) as $p) {
            if (!isset($skip[(string) $p->id])) {
                $urls[] = ['loc' => $o . core_url('page/' . rawurlencode((string) $p->slug)), 'lastmod' => $p->updated_at, 'changefreq' => $d['changefreq'], 'priority' => number_format((float) $d['priority'], 1)];
            }
        }

        return $urls;
    }

    private static function x(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function date(mixed $v): string
    {
        $ts = $v ? (is_numeric($v) ? (int) $v : strtotime((string) $v)) : false;

        return date('c', $ts ?: time());
    }
}
