<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\SeoPro\Models\SeoContentMeta;
use Plugins\SeoPro\Models\SeoForumMeta;

/**
 * Tek çözümleme noktası. `layout.view_data` filtresinden çağrılır; çekirdeğin seo_* anahtarlarını ezer ve
 * hazır `seo_head_html` üretir. Çözümleme sırası (alan bazında ilk dolu değer kazanır):
 *   KONU/İÇERİK override > FORUM > ÜST FORUM > KATEGORİ > KONU TÜRÜ > GLOBAL şablon > çekirdek ayar
 * Tri-state alanlar: NULL = devral, 0/1 = açık değer. Hata = eski head'e düşme (sayfa asla bozulmaz).
 */
final class SeoResolver
{
    private const DEFAULT_TITLE = [
        'home' => '{site_name}',
        'forum' => '{forum_name}{page_suffix}{sep}{category}{sep}{site_name}',
        'topic' => '{topic_title}{page_suffix}{sep}{forum_name}{sep}{site_name}',
        'article' => '{topic_title}{page_suffix}{sep}{category}{sep}{site_name}',
        'profile' => '{username}{sep}{site_name}',
        'page' => '{page_title}{sep}{site_name}',
        'members' => '{page_title}{page_suffix}{sep}{site_name}',
        'search' => '{page_title}{sep}{site_name}',
        'docs_index' => '{doc_title}{sep}{site_name}',
        'doc' => '{page_title}{sep}{doc_section}{sep}{doc_title}',
        'other' => '{page_title}{sep}{site_name}',
        '404' => '{page_title}{sep}{site_name}',
    ];
    private const DEFAULT_DESC = [
        'topic' => '{excerpt_155}',
        'article' => '{excerpt_155}',
        'profile' => '{username} adlı üyenin profili, mesajları ve etkinliği - {site_name}',
        'page' => '{excerpt_155}',
        'doc' => '{excerpt_155}',
    ];
    private const PRIVATE_VIEWS = ['login', 'register', 'forgot_password', 'login_verify', 'register_pending', 'resend_verification', 'reactivate-account', 'security-check', 'maintenance', '403', 'conversations/*', 'notifications/*', 'topics/*', 'posts/*', 'profile/*', 'moderation/*', 'contact/*'];
    private const LIST_VIEWS = ['search', 'members/*', 'online', 'timeline/*', 'edit_history'];

    /** @var array<string, mixed> son çözümleme (denetim/önizleme araçları için) */
    public static array $last = [];

    public static function apply(array $data, string $view): array
    {
        if (!SeoSettings::enabled() || SeoSettings::bool('safe_mode')) {
            return $data;
        }
        try {
            return self::run($data, $view);
        } catch (\Throwable $e) {
            // HookService hataları yutar; sessiz arızayı önlemek için günlüğe yaz. Sayfa eski head ile açılır.
            $msg = '[seopro] ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . ' view=' . $view;
            error_log($msg);
            @file_put_contents(rtrim((string) app()?->getBasePath(), '/' . chr(92)) . '/Content/storage/logs/seopro.log', date('c') . ' ' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);

            return $data;
        }
    }

    // ------------------------------------------------------------------ bağlam

    /** @return array<string, mixed> */
    public static function context(array $data, string $view): array
    {
        $ctx = ['type' => 'other', 'view' => $view, 'forum' => null, 'parent' => null, 'topic' => null, 'user' => null, 'page' => null,
            'ckey_type' => null, 'ckey' => null, 'doc' => null, 'breadcrumb' => [], 'excerpt' => '', 'image' => '',
            'page_n' => 1, 'page_total' => 1];

        $pn = (int) ($_GET['page'] ?? 0);
        $ctx['page_n'] = max(1, $pn ?: (int) ($data['currentPage'] ?? ($data['pagination']['page'] ?? 1)));
        $ctx['page_total'] = max(1, (int) ($data['totalPages'] ?? ($data['pagination']['last_page'] ?? ($data['pagination']['pages'] ?? 1))));

        $home = ['name' => lang('common.home'), 'url' => core_url('')];

        if ($view === '404') {
            $ctx['type'] = '404';
        } elseif ($view === 'index' || $view === 'portal') {
            $ctx['type'] = 'home';
            $ctx['ckey_type'] = 'static';
            $ctx['ckey'] = 'home';
        } elseif ($view === 'forum_display' && !empty($data['forum'])) {
            $ctx['type'] = 'forum';
            $ctx['forum'] = $data['forum'];
            $ctx['parent'] = $data['parent_forum'] ?? null;
            $ctx['breadcrumb'] = array_values(array_filter([
                $home,
                $ctx['parent'] ? ['name' => $ctx['parent']->name, 'url' => self::forumUrl($ctx['parent'], null)] : null,
                ['name' => $ctx['forum']->name, 'url' => self::forumUrl($ctx['forum'], $ctx['parent'])],
            ]));
        } elseif (($view === 'showthread' || $view === 'article/show') && !empty($data['topic'])) {
            // Konu sayfasında topic bir stdClass (toArray), makalede Eloquent modeli: tek biçime indirilir.
            $t = self::normTopic($data['topic']);
            $isArticle = $view === 'article/show' || $t->type === 'article';
            $ctx['type'] = $isArticle ? 'article' : 'topic';
            $ctx['topic'] = $t;
            $ctx['forum'] = self::forumRow($t->forum_id);
            $ctx['parent'] = ($ctx['forum'] && $ctx['forum']->parent_id) ? self::forumRow((int) $ctx['forum']->parent_id) : null;
            $ctx['ckey_type'] = $isArticle ? 'article' : 'topic';
            $ctx['ckey'] = (string) $t->id;
            $first = $data['firstPost'] ?? (is_array($data['posts'] ?? null) ? ($data['posts'][0] ?? null) : null);
            $html = (string) (self::g($first, 'body_html') ?? self::g($first, 'body') ?? self::g($first, 'content') ?? '');
            $ctx['excerpt'] = VariableEngine::clean($html);
            if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $m)) {
                $ctx['image'] = $m[1];
            }
            $ctx['breadcrumb'] = array_values(array_filter([
                $home,
                $ctx['parent'] ? ['name' => $ctx['parent']->name, 'url' => self::forumUrl($ctx['parent'], null)] : null,
                $ctx['forum'] ? ['name' => $ctx['forum']->name, 'url' => self::forumUrl($ctx['forum'], $ctx['parent'])] : null,
                ['name' => $t->title, 'url' => self::topicUrl($t)],
            ]));
        } elseif ($view === 'article/index') {
            $ctx['type'] = 'members';
            $ctx['ckey_type'] = 'static';
            $ctx['ckey'] = 'articles_index';
        } elseif ($view === '@Docs/frontend/show') {
            $ctx['doc'] = ['title' => (string) ($data['docTitle'] ?? ''), 'section' => (string) ($data['currentSection']->title ?? '')];
            if (!empty($data['currentPage'])) {
                $ctx['type'] = 'doc';
                $ctx['ckey_type'] = 'doc_page';
                $ctx['ckey'] = (string) $data['currentPage']->id;
                $ctx['excerpt'] = VariableEngine::clean((string) ($data['content'] ?? ''));
                $ctx['forum'] = $data['currentSection'] ?? null; // doc_section satırı için hedef
            } else {
                $ctx['type'] = 'docs_index';
                $ctx['ckey_type'] = 'static';
                $ctx['ckey'] = 'docs_index';
            }
        } elseif ($view === 'profile' && !empty($data['profileUser'])) {
            $ctx['type'] = 'profile';
            $ctx['user'] = $data['profileUser'];
            $ctx['ckey_type'] = 'user';
            $ctx['ckey'] = (string) $ctx['user']->id;
            $ctx['excerpt'] = VariableEngine::clean((string) ($ctx['user']->bio ?? ''));
        } elseif ($view === 'page' && !empty($data['page'])) {
            $ctx['type'] = 'page';
            $ctx['page'] = $data['page'];
            $ctx['ckey_type'] = 'page';
            $ctx['ckey'] = (string) $data['page']->id;
            $ctx['excerpt'] = VariableEngine::clean((string) ($data['page']->body ?? ''));
        } elseif ($view === 'search') {
            $ctx['type'] = 'search';
            $ctx['ckey_type'] = 'static';
            $ctx['ckey'] = 'search';
        } elseif (self::matches($view, ['members/*', 'members'])) {
            $ctx['type'] = 'members';
            $ctx['ckey_type'] = 'static';
            $ctx['ckey'] = 'members';
        }

        return $ctx;
    }

    private static function matches(string $view, array $patterns): bool
    {
        foreach ($patterns as $p) {
            if (fnmatch($p, $view)) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ satırlar

    /** Zincir satırları tek sorguda (+önbellek). @return list<array{level:string,row:SeoForumMeta}> en özelden en genele */
    private static function chain(array $ctx): array
    {
        $ids = ['forum' => null, 'parent' => null, 'category' => null, 'topic_type' => null, 'doc_section' => null];
        if ($ctx['type'] === 'doc' || ($ctx['type'] === 'docs_index')) {
            if ($ctx['forum']) {
                $ids['doc_section'] = (int) $ctx['forum']->id;
            }
        } elseif ($ctx['forum']) {
            $ids['forum'] = (int) $ctx['forum']->id;
            $ids['category'] = (int) ($ctx['forum']->category_id ?? 0) ?: null;
            if ($ctx['parent']) {
                $ids['parent'] = (int) $ctx['parent']->id;
                $ids['category'] ??= (int) ($ctx['parent']->category_id ?? 0) ?: null;
            }
        }
        if ($ctx['topic']) {
            $ids['topic_type'] = ['topic' => 1, 'question' => 2, 'poll' => 3, 'article' => 4][$ctx['topic']->type ?? 'topic'] ?? 1;
        }
        $key = 'seopro:chain:' . md5(json_encode($ids)) . ':v' . SeoSettings::version();
        $cache = app()?->cache();
        $cached = $cache?->get($key);
        if (is_array($cached)) {
            $rows = $cached;
        } else {
            $q = SeoForumMeta::query()->where('is_enabled', 1)->where(function ($w) use ($ids) {
                foreach ([['forum', $ids['forum'], 'forum'], ['forum', $ids['parent'], 'forum'], ['category', $ids['category'], 'category'], ['article_category', $ids['category'], 'article_category'], ['topic_type', $ids['topic_type'], 'topic_type'], ['doc_section', $ids['doc_section'], 'doc_section']] as [$tt, $id]) {
                    if ($id) {
                        $w->orWhere(fn ($x) => $x->where('target_type', $tt)->where('target_id', $id));
                    }
                }
            });
            $rows = $q->get()->map(fn ($r) => $r->getAttributes())->all();
            $cache?->set($key, $rows, 3600);
        }
        $find = static function (string $tt, ?int $id) use ($rows) {
            foreach ($rows as $r) {
                if ($id && $r['target_type'] === $tt && (int) $r['target_id'] === $id) {
                    return (new SeoForumMeta())->newFromBuilder($r);
                }
            }

            return null;
        };
        $out = [];
        foreach ([['forum', $find('forum', $ids['forum'])], ['parent', $find('forum', $ids['parent'])],
            ['category', $find('category', $ids['category']) ?? $find('article_category', $ids['category'])],
            ['topic_type', $find('topic_type', $ids['topic_type'])], ['doc_section', $find('doc_section', $ids['doc_section'])]] as [$lvl, $row]) {
            if ($row) {
                $out[] = ['level' => $lvl, 'row' => $row];
            }
        }

        return $out;
    }

    private static function contentRow(array $ctx): ?SeoContentMeta
    {
        if (!$ctx['ckey_type']) {
            return null;
        }
        $key = 'seopro:cm:' . $ctx['ckey_type'] . ':' . $ctx['ckey'] . ':v' . SeoSettings::version();
        $cache = app()?->cache();
        $cached = $cache?->get($key);
        if ($cached === 0) {
            return null; // negatif önbellek
        }
        if (is_array($cached)) {
            return (new SeoContentMeta())->newFromBuilder($cached);
        }
        $row = SeoContentMeta::query()->where('content_type', $ctx['ckey_type'])->where('ckey', $ctx['ckey'])->where('is_enabled', 1)->first();
        $cache?->set($key, $row ? $row->getAttributes() : 0, 3600);

        return $row;
    }

    /**
     * İlk dolu değeri döndürür. Katman sırası: içerik satırı, sayfanın kendi satırı, devreden üst satırlar.
     * PAGE alanları üst satırlardan yalnız inherit_children=1 ise geçer; TOPIC alanları her zaman geçer.
     *
     * @param list<array{level:string,row:SeoForumMeta}> $chain
     */
    public static function pick(string $field, array $chain, ?object $content, string $own = 'forum'): mixed
    {
        if ($content && $content->{$field} !== null && $content->{$field} !== '') {
            return $content->{$field};
        }
        $isTopic = in_array($field, SeoForumMeta::TOPIC_FIELDS, true);
        foreach ($chain as $c) {
            $isOwn = $c['level'] === $own;
            if (!$isTopic && !$isOwn && empty($c['row']->inherit_children)) {
                continue;
            }
            if (!$isTopic && $c['level'] === 'topic_type') {
                continue; // tür satırı yalnız konu alanlarını sağlar
            }
            $v = $c['row']->{$field};
            if ($v !== null && $v !== '') {
                return $v;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ ana akış

    private static function run(array $data, string $view): array
    {
        $ctx = self::context($data, $view);
        $chain = self::chain($ctx);
        $content = self::contentRow($ctx);
        // Sayfa alanlarında "kendi" katman: forum sayfası için forum satırı; konu sayfası için hiçbiri (yalnız içerik satırı).
        $own = $ctx['type'] === 'forum' ? 'forum' : ($ctx['type'] === 'docs_index' ? 'doc_section' : '__none__');
        $pageChain = in_array($ctx['type'], ['forum', 'docs_index'], true) ? $chain : [];
        $P = static fn (string $f) => self::pick($f, $pageChain, $content, $own);
        $T = static fn (string $f) => self::pick($f, $chain, null, '__none__');

        // Yönlendirme (forum/içerik satırında 301 hedefi)
        if (($to = $P('redirect_url')) && ($target = RedirectService::safeTarget((string) $to))) {
            $code = (int) ($P('redirect_code') ?: 301);
            RedirectService::send($target, in_array($code, [301, 302, 307, 308], true) ? $code : 301);
        }

        $sep = SeoSettings::get('title_sep', ' - ');
        $siteName = (string) ($data['site_name'] ?? core_config('app.name', ''));
        $coreDesc = (string) ($data['seo_description'] ?? '');
        $coreTitle = (string) ($data['pageTitle'] ?? $siteName);
        $vars = self::variables($ctx, $data, $siteName, $coreDesc, $coreTitle, $sep);

        // 404: yönlendirme kuralı → yoksa gerçek 404 + günlük
        $status = null;
        if ($ctx['type'] === '404') {
            $status = RedirectService::handle404();
        }

        // ---- title
        $tpl = $P('title_tpl')
            ?? (in_array($ctx['type'], ['topic', 'article'], true) ? $T('topic_title_tpl') : null)
            ?? (SeoSettings::get('title_tpl.' . $ctx['type']) ?: null)
            ?? (self::DEFAULT_TITLE[$ctx['type']] ?? self::DEFAULT_TITLE['other']);
        if ($ctx['type'] === 'doc' && !$P('title_tpl')) {
            $tpl = self::pick('topic_title_tpl', $chain, null) ?? $tpl;
        }
        $title = VariableEngine::render((string) $tpl, $vars, $sep, true);
        if ($title === '') {
            $title = $siteName;
        }

        // ---- description
        $dtpl = $P('meta_desc')
            ?? (in_array($ctx['type'], ['topic', 'article', 'doc'], true) ? $T('topic_desc_tpl') : null)
            ?? (SeoSettings::get('desc_tpl.' . $ctx['type']) ?: null)
            ?? (self::DEFAULT_DESC[$ctx['type']] ?? null);
        $desc = $dtpl !== null ? VariableEngine::render((string) $dtpl, $vars, $sep) : '';
        if ($desc === '' && $ctx['type'] === 'forum') {
            $fd = VariableEngine::clean((string) ($ctx['forum']->description ?? ''));
            $desc = $fd !== '' ? $fd : lang('seopro.forum_default_desc', ['forum' => (string) $ctx['forum']->name, 'count' => (int) ($ctx['forum']->topic_count ?? 0)]);
        }
        if ($desc === '') {
            $desc = VariableEngine::clean($coreDesc);
        }
        $desc = VariableEngine::cut($desc, max(80, SeoSettings::int('desc_max_chars', 160)));

        $keywords = (string) ($P('keywords') ?? ($data['seo_keywords'] ?? ''));

        // ---- robots / canonical
        $robots = self::robots($ctx, $data, $P, $T, $chain, $content);
        $canonical = self::canonical($ctx, $data, $P);

        // ---- sosyal
        $img = (string) ($P('og_image') ?? ($T('topic_og_image') ?? ''));
        if ($img === '' && in_array($ctx['type'], ['topic', 'article'], true)) {
            $img = $ctx['image'];
        }
        if ($img === '' && $ctx['forum'] && !empty($ctx['forum']->image_url) && $ctx['type'] !== 'doc') {
            $img = (string) $ctx['forum']->image_url;
        }
        if ($img === '') {
            $img = SeoSettings::get('og_default_image') ?: (string) ($data['og_image'] ?? '');
        }
        $ogTitleTpl = $P('og_title') ?? (in_array($ctx['type'], ['topic', 'article'], true) ? $T('topic_og_title_tpl') : null);
        $ogTitle = $ogTitleTpl ? VariableEngine::render((string) $ogTitleTpl, $vars, $sep) : self::stripSite($title, $siteName, $sep);
        $ogDesc = VariableEngine::cut(VariableEngine::render((string) ($P('og_desc') ?? ''), $vars, $sep) ?: $desc, 300);
        $twImg = (string) ($P('tw_image') ?? $img);
        $result = [
            'type' => $ctx['type'], 'title' => $title, 'description' => $desc, 'keywords' => $keywords,
            'robots' => $robots['content'], 'noindex' => $robots['noindex'], 'robots_reasons' => $robots['reasons'],
            'canonical' => $canonical, 'h1' => (string) ($P('h1') ? VariableEngine::render((string) $P('h1'), $vars, $sep) : ''),
            'og' => [
                'type' => (string) ($P('og_type') ?? (in_array($ctx['type'], ['topic', 'article'], true) ? 'article' : ($ctx['type'] === 'profile' ? 'profile' : 'website'))),
                'title' => $ogTitle, 'description' => $ogDesc, 'image' => self::abs($img), 'url' => $canonical,
                'site_name' => $siteName, 'locale' => str_replace('-', '_', (string) ($data['locale'] ?? 'tr')) === 'tr' ? 'tr_TR' : 'en_US',
            ],
            'twitter' => [
                'card' => (string) ($P('tw_card') ?? SeoSettings::get('tw_card', 'summary_large_image')),
                'title' => $P('tw_title') ? VariableEngine::render((string) $P('tw_title'), $vars, $sep) : $ogTitle,
                'description' => $P('tw_desc') ? VariableEngine::render((string) $P('tw_desc'), $vars, $sep) : $ogDesc,
                'image' => self::abs($twImg), 'site' => (string) ($P('tw_site') ?? SeoSettings::get('tw_site')), 'creator' => (string) ($P('tw_creator') ?? ''),
            ],
            'hreflang' => self::hreflang($P),
            'prev' => null, 'next' => null,
            'verify' => [
                'google-site-verification' => SeoSettings::get('verify.google'), 'msvalidate.01' => SeoSettings::get('verify.bing'),
                'yandex-verification' => SeoSettings::get('verify.yandex'), 'p:domain_verify' => SeoSettings::get('verify.pinterest'),
                'baidu-site-verification' => SeoSettings::get('verify.baidu'),
            ],
            'breadcrumb' => $ctx['breadcrumb'], 'jsonld' => [],
        ];
        if (SeoSettings::bool('rel_prevnext', true) && $ctx['page_total'] > 1) {
            $result['prev'] = $ctx['page_n'] > 1 ? self::withPage($canonical, $ctx['page_n'] - 1) : null;
            $result['next'] = $ctx['page_n'] < $ctx['page_total'] ? self::withPage($canonical, $ctx['page_n'] + 1) : null;
        }
        $result['jsonld'] = SchemaBuilder::build($ctx, $result, $data, $P, $T, $content);

        // ---- HTTP başlıkları (çıktıdan önce)
        if (!headers_sent()) {
            if ($status !== null) {
                http_response_code($status);
            }
            if ($result['noindex']) {
                header('X-Robots-Tag: ' . $result['robots'], true);
            }
        }
        self::$last = $result;

        // ---- $data'yı ez
        $data['pageTitle'] = $data['pageTitle'] ?? $title;
        $data['seo_title'] = $title;
        $data['seo_description'] = $desc;
        $data['seo_keywords'] = $keywords;
        $data['canonical_url'] = $canonical;
        $data['og_title'] = $ogTitle;
        $data['og_description'] = $ogDesc;
        $data['og_image'] = $result['og']['image'];
        $data['og_type'] = $result['og']['type'];
        $data['seo_h1'] = $result['h1'];
        $data['seo_intro_html'] = $own !== '__none__' ? self::safeHtml((string) ($P('intro_html') ?? '')) : '';
        $data['seo_outro_html'] = $own !== '__none__' ? self::safeHtml((string) ($P('outro_html') ?? '')) : '';
        $data['seo_intro_position'] = (string) ($P('intro_position') ?? 'above_list');
        $data['seo_breadcrumb_names'] = [];
        $data['seo_pro'] = true;
        $data['seo_head_html'] = SeoHeadRenderer::render($result);

        return $data;
    }

    // ------------------------------------------------------------------ parçalar

    /** @return array<string, scalar|null> */
    private static function variables(array $ctx, array $data, string $siteName, string $coreDesc, string $coreTitle, string $sep): array
    {
        $n = $ctx['page_n'];
        $forum = $ctx['forum'];
        $t = $ctx['topic'];
        $v = [
            'site_name' => $siteName, 'site_desc' => $coreDesc, 'page_n' => $n, 'page_total' => $ctx['page_total'], 'page' => $n,
            'page_suffix' => $n > 1 ? $sep . lang('seopro.page_word', ['n' => $n]) : '',
            'forum_name' => $forum->name ?? '', 'forum_desc' => $forum->description ?? '', 'parent_forum' => $ctx['parent']->name ?? '',
            'category' => '', 'total_topics' => (int) ($forum->topic_count ?? 0), 'total_posts' => (int) ($forum->post_count ?? 0),
            'excerpt' => $ctx['excerpt'], 'year' => date('Y'), 'locale' => (string) ($data['locale'] ?? ''),
            'page_title' => $ctx['type'] === 'page' ? ($ctx['page']->title ?? $coreTitle) : $coreTitle,
            'query' => (string) ($_GET['q'] ?? ($_GET['query'] ?? '')),
            'doc_title' => $ctx['doc']['title'] ?? '', 'doc_section' => $ctx['doc']['section'] ?? '',
        ];
        if ($forum && !empty($forum->category_id)) {
            $v['category'] = (string) (DB::table('categories')->where('id', $forum->category_id)->value('name') ?? '');
        }
        if ($t) {
            $v += [
                'topic_title' => $t->title, 'topic_type' => $t->type, 'topic_replies' => (int) $t->reply_count, 'topic_views' => (int) $t->view_count,
                'author' => $t->author, 'first_poster' => $t->author, 'last_poster' => $t->last_poster,
                'date' => $t->created_at ? date('d.m.Y', $t->created_at) : '',
                'date_modified' => ($t->updated_at ?? $t->created_at) ? date('d.m.Y', (int) ($t->updated_at ?? $t->created_at)) : '',
                'topic_tags' => implode(', ', array_map(fn ($x) => (string) self::g($x, 'name', ''), (array) ($data['topicTags'] ?? []))),
                'article_title' => $t->title,
            ];
        }
        if ($ctx['user']) {
            $u = $ctx['user'];
            $v += ['username' => $u->username, 'user_posts' => (int) ($u->message_count ?? 0), 'user_joined' => $u->created_at ? $u->created_at->format('d.m.Y') : ''];
        }
        // {excerpt_155} gibi sınırlı varyantlar motor tarafında kesilir.
        return $v;
    }

    /** @return array{content:string,noindex:bool,reasons:list<string>} */
    private static function robots(array $ctx, array $data, \Closure $P, \Closure $T, array $chain, ?object $content): array
    {
        $f = ['index' => true, 'follow' => true, 'noarchive' => false, 'nosnippet' => false, 'noimageindex' => false,
            'max_snippet' => null, 'max_image' => null, 'max_video' => null, 'extra' => ''];
        foreach (array_filter(array_map('trim', explode(',', SeoSettings::get('default_robots', 'index,follow')))) as $tok) {
            if ($tok === 'noindex') {
                $f['index'] = false;
            } elseif ($tok === 'nofollow') {
                $f['follow'] = false;
            } elseif (str_starts_with($tok, 'max-snippet:')) {
                $f['max_snippet'] = (int) substr($tok, 12);
            } elseif (str_starts_with($tok, 'max-image-preview:')) {
                $f['max_image'] = substr($tok, 18);
            } elseif (str_starts_with($tok, 'max-video-preview:')) {
                $f['max_video'] = (int) substr($tok, 18);
            } elseif ($tok === 'noarchive' || $tok === 'nosnippet' || $tok === 'noimageindex') {
                $f[$tok] = true;
            }
        }
        $reasons = [];
        $view = (string) $ctx['view'];
        $hard = false; // yöneticinin açık 'index'i bile aşamayacağı kurallar

        // (b) görünüm türü
        if (self::matches($view, self::PRIVATE_VIEWS) || in_array($ctx['type'], ['404'], true)) {
            $f['index'] = false;
            $f['follow'] = in_array($ctx['type'], ['404'], true);
            $hard = true;
            $reasons[] = 'view:' . $view;
        } elseif (self::matches($view, self::LIST_VIEWS) && ($ctx['type'] !== 'members' || in_array('members_list', explode(',', SeoSettings::get('noindex_views')), true))) {
            if (in_array($ctx['type'] === 'search' ? 'search' : 'members_list', explode(',', SeoSettings::get('noindex_views')), true)) {
                $f['index'] = false;
                $reasons[] = 'list:' . $view;
            }
        }

        // (c) açık robots_* değerleri
        $explicit = $P('robots_index');
        foreach (['follow', 'noarchive', 'nosnippet', 'noimageindex'] as $k) {
            $val = $P('robots_' . $k);
            if ($val !== null) {
                $f[$k] = $k === 'follow' ? (bool) $val : (bool) $val;
            }
        }
        foreach (['max_snippet', 'max_image', 'max_video'] as $k) {
            $val = $P('robots_' . $k);
            if ($val !== null) {
                $f[$k] = $val;
            }
        }
        if (($x = $P('robots_extra')) !== null) {
            $f['extra'] = preg_replace('/[^a-z0-9:_ ,\/-]/i', '', (string) $x) ?? '';
        }
        $locked = false;
        if ($explicit !== null && !$hard) {
            $f['index'] = (bool) $explicit;
            $locked = (bool) $explicit; // yönetici açıkça index dedi: otomasyon noindex yapamaz (gizlilik kuralları hariç)
            $reasons[] = $explicit ? 'explicit:index' : 'explicit:noindex';
        }

        // (d) konu kuralları
        $t = $ctx['topic'];
        if ($t) {
            $nonPublic = !empty($t->deleted_at) || !empty($t->is_private) || (($t->status ?? null) !== null && $t->status !== \App\Models\Topic::STATUS_PUBLISHED);
            if ($nonPublic) {
                $f['index'] = false;
                $hard = true;
                $reasons[] = 'topic:nonpublic';
            } elseif (!$locked) {
                if ($ctx['forum'] && isset($ctx['forum']->indexing_mode) && (int) $ctx['forum']->indexing_mode === 0 && $T('noindex_topics') === null) {
                    $f['index'] = false;
                    $reasons[] = 'forum:indexing_mode';
                }
                if ((int) ($T('noindex_topics') ?? 0) === 1) {
                    $f['index'] = false;
                    $reasons[] = 'chain:noindex_topics';
                }
                $min = $T('noindex_topics_min_replies');
                if ($min !== null && (int) $t->reply_count < (int) $min) {
                    $f['index'] = false;
                    $reasons[] = 'chain:min_replies';
                }
            }
        }
        if (!$locked && !$hard) {
            // (e) sayfalama
            $from = SeoSettings::int('noindex_paginated_from', 0);
            $np = $P('noindex_paginated');
            if ($ctx['page_n'] > 1 && ($np !== null ? (bool) $np : ($from > 0 && $ctx['page_n'] >= $from))) {
                $f['index'] = false;
                $reasons[] = 'paginated';
            }
            // (f) boş forum
            if ($ctx['type'] === 'forum' && (int) ($ctx['forum']->topic_count ?? 0) === 0 && (int) ($P('noindex_empty') ?? 0) === 1) {
                $f['index'] = false;
                $reasons[] = 'empty';
            }
            // (g) profil
            if ($ctx['type'] === 'profile') {
                $min = SeoSettings::int('profile_noindex_min_posts', 0);
                if ($min > 0 && (int) ($ctx['user']->message_count ?? 0) < $min) {
                    $f['index'] = false;
                    $reasons[] = 'profile:min_posts';
                }
            }
            // (h) filtre / sıralama parametreleri
            $params = array_keys($_GET);
            $filter = array_intersect($params, ['sort', 'period', 'tag', 'prefix', 'filter', 'order']);
            if ($filter && in_array('sort_params', explode(',', SeoSettings::get('noindex_views')), true)) {
                $f['index'] = false;
                $reasons[] = 'params';
            }
        }
        // Yerel/staging ortamında otomatik noindex
        if (SeoGuard::isStaging()) {
            $f['index'] = false;
            $reasons[] = 'staging';
        }

        $tok = [$f['index'] ? 'index' : 'noindex', $f['follow'] ? 'follow' : 'nofollow'];
        if ($f['index']) {
            foreach (['noarchive', 'nosnippet', 'noimageindex'] as $k) {
                if ($f[$k]) {
                    $tok[] = $k;
                }
            }
            if ($f['max_snippet'] !== null) {
                $tok[] = 'max-snippet:' . (int) $f['max_snippet'];
            }
            if ($f['max_image'] !== null && in_array($f['max_image'], ['none', 'standard', 'large'], true)) {
                $tok[] = 'max-image-preview:' . $f['max_image'];
            }
            if ($f['max_video'] !== null) {
                $tok[] = 'max-video-preview:' . (int) $f['max_video'];
            }
            if ($f['extra'] !== '') {
                $tok[] = trim($f['extra']);
            }
        }

        return ['content' => implode(',', $tok), 'noindex' => !$f['index'], 'reasons' => $reasons];
    }

    private static function canonical(array $ctx, array $data, \Closure $P): string
    {
        $mode = (string) ($P('canonical_mode') ?? 'self');
        if ($mode === 'custom' && ($u = RedirectService::safeTarget((string) $P('canonical_url')))) {
            return self::abs($u);
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) parse_url($uri, PHP_URL_PATH);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $q);
        $strip = array_filter(array_map('trim', explode(',', SeoSettings::get('canonical_strip_params', ''))));
        foreach (array_keys($q) as $k) {
            foreach ($strip as $pat) {
                if (fnmatch($pat, (string) $k)) {
                    unset($q[$k]);
                    break;
                }
            }
        }
        $keepPage = SeoSettings::bool('canonical_keep_page', true) && $mode !== 'first_page';
        if (!$keepPage || (int) ($q['page'] ?? 1) <= 1) {
            unset($q['page']);
        }
        ksort($q);
        // Sayfalamayla ilgisiz bilinmeyen parametreler de canonical'a girmez (yinelenen içerik): yalnız page korunur.
        $q = isset($q['page']) ? ['page' => (int) $q['page']] : [];

        return self::origin() . $path . ($q ? '?' . http_build_query($q) : '');
    }

    private static function withPage(string $canonical, int $page): string
    {
        $base = (string) strtok($canonical, '?');

        return $page <= 1 ? $base : $base . '?page=' . $page;
    }

    /** @return list<array{lang:string,url:string}> */
    private static function hreflang(\Closure $P): array
    {
        if (!SeoSettings::bool('hreflang_enabled')) {
            return [];
        }
        $json = $P('hreflang');
        $arr = $json ? json_decode((string) $json, true) : null;
        $out = [];
        if (is_array($arr)) {
            foreach ($arr as $lang => $url) {
                if (preg_match('/^(x-default|[a-z]{2}(-[A-Za-z]{2})?)$/', (string) $lang) && ($u = RedirectService::safeTarget((string) $url))) {
                    $out[] = ['lang' => (string) $lang, 'url' => self::abs($u)];
                }
            }
        }

        return $out;
    }

    /** "Başlık - Site" → "Başlık" (OG başlığında site adı og:site_name'de zaten var). */
    private static function stripSite(string $title, string $site, string $sep): string
    {
        $suffix = trim($sep) . ' ' . $site;
        $t = rtrim($title);
        if ($site !== '' && str_ends_with($t, $suffix) && mb_strlen($t) > mb_strlen($suffix) + 2) {
            return rtrim(mb_substr($t, 0, -mb_strlen($suffix)), " \t-–—|");
        }

        return $title;
    }

    /** intro/outro: küçük beyaz liste (script, iframe, olay işleyicileri ve style atılır). */
    public static function safeHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $html = strip_tags($html, '<p><h2><h3><h4><ul><ol><li><a><strong><b><em><i><br><blockquote>');
        $html = preg_replace_callback('/<(\w+)((?:\s[^>]*)?)>/', static function ($m) {
            $tag = strtolower($m[1]);
            if ($tag === 'a') {
                $href = '#';
                if (preg_match('/\shref\s*=\s*"([^"]*)"/i', $m[2], $h) && preg_match('~^(https?://|/|#|mailto:)~i', trim($h[1]))) {
                    $href = trim($h[1]);
                }

                return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" rel="noopener">';
            }

            return '<' . $tag . '>';
        }, $html) ?? '';

        return $html;
    }

    // ------------------------------------------------------------------ URL yardımcıları

    public static function origin(): string
    {
        $u = (string) core_config('app.url', '');
        $p = parse_url($u);
        if (!empty($p['host'])) {
            return ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        }

        return ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    public static function abs(string $u): string
    {
        $u = trim($u);
        if ($u === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $u)) {
            return $u;
        }
        if (str_starts_with($u, '//')) {
            return 'https:' . $u;
        }
        $path = str_starts_with($u, '/') ? $u : core_url($u);
        if (str_starts_with($u, 'uploads/') || str_starts_with($u, 'img/')) {
            return function_exists('asset_url') ? (preg_match('~^https?://~', asset_url($u)) ? asset_url($u) : self::origin() . asset_url($u)) : self::origin() . core_url($u);
        }

        return self::origin() . $path;
    }

    public static function forumUrl(object $forum, ?object $parent): string
    {
        return self::origin() . core_url('forum/' . ($parent ? $parent->slug . '/' : '') . $forum->slug);
    }

    public static function topicUrl(object $t): string
    {
        $path = function_exists('topic_url_path_by_id') ? topic_url_path_by_id((int) $t->id) : (string) $t->id;
        $isArticle = ($t->type ?? '') === 'article';
        if ($isArticle && function_exists('article_url_path_by_id')) {
            return self::origin() . core_url(article_url_path_by_id((int) $t->id));
        }

        return self::origin() . core_url('topic/' . $path);
    }

    // ------------------------------------------------------------------ veri yardımcıları

    /** Dizi veya nesneden güvenli okuma. */
    public static function g(mixed $o, string $k, mixed $d = null): mixed
    {
        if (is_array($o)) {
            return $o[$k] ?? $d;
        }
        if (is_object($o)) {
            try {
                return $o->{$k} ?? $d;
            } catch (\Throwable $e) {
                return $d;
            }
        }

        return $d;
    }

    public static function ts(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->getTimestamp();
        }
        if (is_int($v)) {
            return $v;
        }
        $t = strtotime((string) $v);

        return $t ?: null;
    }

    /** Konu: stdClass/dizi/Eloquent → sabit alanlı stdClass (tarihler unix zamanı). */
    public static function normTopic(mixed $t): object
    {
        $uid = (int) self::g($t, 'user_id', 0);
        $author = (string) (self::g(self::g($t, 'user'), 'username') ?? '');
        if ($author === '' && $uid > 0) {
            $author = self::cachedName('users', 'username', $uid);
        }
        $lp = (int) self::g($t, 'last_post_user_id', 0);
        $last = (string) (self::g(self::g($t, 'lastPostUser'), 'username') ?? (self::g($t, 'last_post_username') ?? ''));
        if ($last === '' && $lp > 0) {
            $last = self::cachedName('users', 'username', $lp);
        }

        return (object) [
            'id' => (int) self::g($t, 'id', 0), 'title' => (string) self::g($t, 'title', ''), 'type' => (string) (self::g($t, 'type') ?: 'topic'),
            'forum_id' => (int) self::g($t, 'forum_id', 0), 'user_id' => $uid, 'reply_count' => (int) self::g($t, 'reply_count', 0), 'view_count' => (int) self::g($t, 'view_count', 0),
            'created_at' => self::ts(self::g($t, 'created_at')), 'updated_at' => self::ts(self::g($t, 'updated_at')), 'last_post_at' => self::ts(self::g($t, 'last_post_at')),
            'is_private' => (int) self::g($t, 'is_private', 0), 'status' => self::g($t, 'status'), 'deleted_at' => self::g($t, 'deleted_at'),
            'accepted_post_id' => (int) self::g($t, 'accepted_post_id', 0), 'author' => $author, 'last_poster' => $last,
        ];
    }

    private static function cachedName(string $table, string $col, int $id): string
    {
        $key = 'seopro:n:' . $table . ':' . $id;
        $c = app()?->cache();
        $v = $c?->get($key);
        if (!is_string($v)) {
            $v = (string) (DB::table($table)->where('id', $id)->value($col) ?? '');
            $c?->set($key, $v, 600);
        }

        return $v;
    }

    /** Forum satırı (önbellekli, düz nesne). */
    public static function forumRow(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }
        $key = 'seopro:forum:' . $id . ':v' . SeoSettings::version();
        $c = app()?->cache();
        $v = $c?->get($key);
        if ($v === 0) {
            return null;
        }
        if (!is_array($v)) {
            $row = DB::table('forums')->where('id', $id)->first(['id', 'category_id', 'parent_id', 'name', 'slug', 'description', 'image_url', 'topic_count', 'post_count', 'indexing_mode']);
            $v = $row ? (array) $row : 0;
            $c?->set($key, $v, 600);
            if ($v === 0) {
                return null;
            }
        }

        return (object) $v;
    }
}
