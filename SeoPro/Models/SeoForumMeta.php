<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Models;

use Illuminate\Database\Eloquent\Model;

/** Kategori / forum / konu türü / makale kategorisi / döküman bölümü SEO satırı. Alanlar için bkz. migrasyon 2026_10_06_000001. */
class SeoForumMeta extends Model
{
    protected $table = 'seo_forum_meta';
    protected $guarded = ['id'];

    public const TARGET_TYPES = ['category', 'forum', 'topic_type', 'article_category', 'doc_section'];
    /** topic_type hedef id'leri */
    public const TOPIC_TYPES = [1 => 'topic', 2 => 'question', 3 => 'poll', 4 => 'article'];

    /** Düzenlenebilir sütunlar (form + CSV + toplu işlem tek kaynak). */
    public const FIELDS_TEXT = [
        'title_tpl', 'meta_desc', 'keywords', 'h1', 'breadcrumb_name', 'intro_html', 'outro_html', 'intro_position',
        'robots_max_image', 'robots_extra', 'canonical_mode', 'canonical_url',
        'og_title', 'og_desc', 'og_image', 'og_type', 'tw_card', 'tw_title', 'tw_desc', 'tw_image', 'tw_site', 'tw_creator',
        'schema_type', 'schema_extra', 'sitemap_changefreq', 'hreflang', 'redirect_url',
        'topic_title_tpl', 'topic_desc_tpl', 'topic_og_title_tpl', 'topic_og_image', 'topic_schema_type', 'sitemap_topics_changefreq', 'notes',
    ];
    /** NULL = devral, 0/1 = açık değer */
    public const FIELDS_TRI = [
        'robots_index', 'robots_follow', 'robots_noarchive', 'robots_nosnippet', 'robots_noimageindex',
        'noindex_paginated', 'noindex_empty', 'noindex_topics', 'sitemap_include', 'sitemap_topics_include',
    ];
    public const FIELDS_INT = ['robots_max_snippet', 'robots_max_video', 'redirect_code', 'noindex_topics_min_replies'];
    public const FIELDS_DEC = ['sitemap_priority', 'sitemap_topics_priority'];

    /** Yalnız o hedefin kendi sayfasını etkileyen alanlar (çocuklara inherit_children=1 ise geçer). */
    public const PAGE_FIELDS = [
        'title_tpl', 'meta_desc', 'keywords', 'h1', 'breadcrumb_name', 'intro_html', 'outro_html', 'intro_position',
        'robots_index', 'robots_follow', 'robots_noarchive', 'robots_nosnippet', 'robots_noimageindex', 'robots_max_snippet',
        'robots_max_image', 'robots_max_video', 'robots_extra', 'noindex_paginated', 'noindex_empty',
        'canonical_mode', 'canonical_url', 'og_title', 'og_desc', 'og_image', 'og_type',
        'tw_card', 'tw_title', 'tw_desc', 'tw_image', 'tw_site', 'tw_creator', 'schema_type', 'schema_extra',
        'sitemap_include', 'sitemap_priority', 'sitemap_changefreq', 'hreflang',
    ];
    /** Hedefin altındaki tüm konulara zincirle geçen alanlar. */
    public const TOPIC_FIELDS = [
        'topic_title_tpl', 'topic_desc_tpl', 'topic_og_title_tpl', 'topic_og_image', 'topic_schema_type',
        'noindex_topics', 'noindex_topics_min_replies', 'sitemap_topics_include', 'sitemap_topics_priority', 'sitemap_topics_changefreq',
    ];

    public static function allFields(): array
    {
        return array_merge(self::FIELDS_TEXT, self::FIELDS_TRI, self::FIELDS_INT, self::FIELDS_DEC);
    }
}
