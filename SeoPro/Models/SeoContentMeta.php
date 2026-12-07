<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Models;

use Illuminate\Database\Eloquent\Model;

/** Tek konu / makale / sayfa / etiket / üye / döküman / statik sayfa için SEO override. */
class SeoContentMeta extends Model
{
    protected $table = 'seo_content_meta';
    protected $guarded = ['id'];

    public const TYPES = ['topic', 'article', 'page', 'tag', 'user', 'doc_page', 'doc_section', 'static'];
    public const STATIC_KEYS = ['home', 'forum_index', 'members', 'articles_index', 'docs_index', 'search'];

    /** Forum tablosundaki ortak alanların içerik karşılığı (title_tpl yerine title değil: aynı ad, tek mantık). */
    public const FIELDS_TEXT = [
        'title_tpl', 'meta_desc', 'keywords', 'h1', 'breadcrumb_name', 'robots_max_image', 'robots_extra', 'canonical_mode', 'canonical_url',
        'og_title', 'og_desc', 'og_image', 'og_type', 'tw_card', 'tw_title', 'tw_desc', 'tw_image', 'tw_site', 'tw_creator',
        'schema_type', 'schema_extra', 'sitemap_changefreq', 'hreflang', 'redirect_url', 'faq_json',
    ];
    public const FIELDS_TRI = ['robots_index', 'robots_follow', 'robots_noarchive', 'robots_nosnippet', 'robots_noimageindex', 'noindex_paginated', 'noindex_empty', 'sitemap_include'];
    public const FIELDS_INT = ['robots_max_snippet', 'robots_max_video', 'redirect_code'];
    public const FIELDS_DEC = ['sitemap_priority'];

    public static function allFields(): array
    {
        return array_merge(self::FIELDS_TEXT, self::FIELDS_TRI, self::FIELDS_INT, self::FIELDS_DEC);
    }
}
