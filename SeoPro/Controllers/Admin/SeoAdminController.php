<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Controllers\Admin;

use App\Controllers\AdminController;
use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\SeoPro\Models\SeoContentMeta;
use Plugins\SeoPro\Models\SeoForumMeta;
use Plugins\SeoPro\Models\SeoRedirect;
use Plugins\SeoPro\Services\AuditService;
use Plugins\SeoPro\Services\CsvService;
use Plugins\SeoPro\Services\FieldSpec;
use Plugins\SeoPro\Services\RedirectService;
use Plugins\SeoPro\Services\RobotsService;
use Plugins\SeoPro\Services\SeoGuard;
use Plugins\SeoPro\Services\SeoSettings;
use Plugins\SeoPro\Services\SitemapService;
use Plugins\SeoPro\Services\VariableEngine;

/** SEO Pro yönetimi: tüm sekmeler tek denetleyicide (izinler: seo.manage / seo.edit_content / seo.view_audit). */
class SeoAdminController extends AdminController
{
    private const TPL_TYPES = ['home', 'forum', 'topic', 'article', 'profile', 'page', 'members', 'search', 'docs_index', 'doc', '404'];
    private const VIEW_FLAGS = ['search', 'login', 'register', 'tag_filter', 'sort_params', 'members_list'];
    private const CONFIRM_TEXT = 'SİTEYİ KAPAT';

    // ------------------------------------------------------------------ yardımcılar

    private function url(string $suffix = ''): string
    {
        return core_url(env('ADMIN_PATH', 'admin') . '/seo' . ($suffix !== '' ? '/' . ltrim($suffix, '/') : ''));
    }

    private function need(string $perm): User
    {
        $u = $this->app->auth()->user();
        if (!$u instanceof User || !\App\Services\Moderation\ModPermissionService::can($u, $perm)) {
            $this->forbidden();
        }

        return $u;
    }

    private function csrf(string $back): void
    {
        if (!core_csrf_valid('seopro_admin', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('error', lang('common.invalid_csrf'));
            $this->redirect($this->url($back));
        }
    }

    private function flash(string $type, string $msg): void
    {
        $this->app->session()->getFlashBag()->add($type, $msg);
    }

    private function done(string $msg, string $back = ''): never
    {
        $this->flash('success', $msg);
        $this->redirect($this->url($back));
    }

    private function render(string $view, string $tab, array $data = []): string
    {
        return $this->view('@SeoPro/admin/' . $view, $data + [
            'tab' => $tab, 'pageTitle' => lang('seopro.admin_title'),
            'canManage' => \App\Services\Moderation\ModPermissionService::can($this->app->auth()->user(), 'seo.manage'),
            'staging' => SeoGuard::isStaging(),
        ]);
    }

    /** Değişiklik sonrası önbellek sürümü + sitemap önbelleği temizlenir. */
    private function changed(): void
    {
        SeoSettings::bump();
        SitemapService::flush();
    }

    // ------------------------------------------------------------------ Genel

    public function general(): string
    {
        $this->need('seo.view_audit');
        $problems = isset($_GET['check']) ? SeoGuard::homepageProblems() : [];
        $noindexRatio = null;
        $auditRows = (int) DB::table('seo_audit_results')->count();
        if ($auditRows > 0) {
            $noindexRatio = (int) round(DB::table('seo_audit_results')->where('is_indexable', 0)->count() * 100 / $auditRows);
        }

        return $this->render('general', 'general', [
            's' => SeoSettings::all(), 'problems' => $problems, 'checked' => isset($_GET['check']),
            'physicalRobots' => SeoGuard::physicalRobots(), 'noindexRatio' => $noindexRatio,
            'noindexForums' => (int) DB::table('seo_forum_meta')->where('target_type', 'forum')->where(fn ($q) => $q->where('robots_index', 0)->orWhere('noindex_topics', 1))->count(),
            'openFourOhFour' => (int) DB::table('seo_404_log')->where('status', 'open')->count(),
            'auditScore' => SeoSettings::get('audit_score', '-'), 'auditAt' => SeoSettings::get('audit_last_run'),
            'viewFlags' => self::VIEW_FLAGS, 'enabledViews' => array_filter(explode(',', SeoSettings::get('noindex_views'))),
            'confirmText' => self::CONFIRM_TEXT,
        ]);
    }

    public function generalSave(): void
    {
        $this->need('seo.manage');
        $this->csrf('');
        $bool = ['enabled', 'safe_mode', 'canonical_keep_page', 'rel_prevnext', 'hreflang_enabled', 'force_index', 'schema.organization', 'schema.website', 'schema.searchaction',
            'schema.breadcrumb', 'schema.discussion', 'schema.article', 'schema.profile', 'schema.collection'];
        foreach ($bool as $k) {
            SeoSettings::set($k, isset($_POST[str_replace('.', '_', $k)]) ? '1' : '0');
        }
        // Site geneli noindex güvenlik freni: yalnızca "SİTEYİ KAPAT" yazılarak onaylanır.
        $robots = trim((string) ($_POST['default_robots'] ?? ''));
        $robots = preg_replace('/[^a-z0-9:\-, ]/i', '', $robots) ?? '';
        if (stripos($robots, 'noindex') !== false && stripos(SeoSettings::get('default_robots'), 'noindex') === false && trim((string) ($_POST['confirm_text'] ?? '')) !== self::CONFIRM_TEXT) {
            $this->flash('error', lang('seopro.err_confirm_noindex', ['text' => self::CONFIRM_TEXT]));
            $robots = SeoSettings::get('default_robots', 'index,follow');
        }
        SeoSettings::set('default_robots', $robots !== '' ? $robots : 'index,follow');
        SeoSettings::set('title_sep', mb_substr((string) ($_POST['title_sep'] ?? ' - '), 0, 6) ?: ' - ');
        SeoSettings::set('canonical_strip_params', preg_replace('/[^a-z0-9_*,\-]/i', '', (string) ($_POST['canonical_strip_params'] ?? '')) ?? '');
        $views = array_values(array_intersect((array) ($_POST['noindex_views'] ?? []), self::VIEW_FLAGS));
        SeoSettings::set('noindex_views', implode(',', $views));
        foreach (['noindex_paginated_from', 'profile_noindex_min_posts'] as $k) {
            SeoSettings::set($k, (string) max(0, min(1000, (int) ($_POST[$k] ?? 0))));
        }
        foreach (['org.name', 'org.logo', 'org.email', 'og_default_image', 'tw_site', 'redirect_allowed_hosts'] as $k) {
            SeoSettings::set($k, mb_substr(trim((string) ($_POST[str_replace('.', '_', $k)] ?? '')), 0, 300));
        }
        SeoSettings::set('org.same_as', mb_substr(trim((string) ($_POST['org_same_as'] ?? '')), 0, 2000));
        SeoSettings::set('tw_card', in_array($_POST['tw_card'] ?? '', ['summary', 'summary_large_image'], true) ? (string) $_POST['tw_card'] : 'summary_large_image');
        foreach (['google', 'bing', 'yandex', 'pinterest', 'baidu'] as $v) {
            $val = trim((string) ($_POST['verify_' . $v] ?? ''));
            SeoSettings::set('verify.' . $v, preg_match('/^[A-Za-z0-9_\-]{0,120}$/', $val) ? $val : '');
        }
        $this->changed();
        $this->done(lang('seopro.saved'));
    }

    // ------------------------------------------------------------------ Şablonlar

    public function templates(): string
    {
        $this->need('seo.view_audit');

        return $this->render('templates', 'templates', ['types' => self::TPL_TYPES, 's' => SeoSettings::all(), 'vars' => VariableEngine::NAMES]);
    }

    public function templatesSave(): void
    {
        $this->need('seo.manage');
        $this->csrf('templates');
        foreach (self::TPL_TYPES as $t) {
            SeoSettings::set('title_tpl.' . $t, mb_substr(trim((string) ($_POST['title_' . $t] ?? '')), 0, 255));
            SeoSettings::set('desc_tpl.' . $t, mb_substr(trim((string) ($_POST['desc_' . $t] ?? '')), 0, 500));
        }
        SeoSettings::set('desc_max_chars', (string) max(80, min(320, (int) ($_POST['desc_max_chars'] ?? 160))));
        $this->changed();
        $this->done(lang('seopro.saved'), 'templates');
    }

    // ------------------------------------------------------------------ Forumlar & kategoriler

    /** @return array{type:string,id:int,name:string,url:string,parent_type:?string,parent_id:?int}|null */
    private function target(string $type, int $id): ?array
    {
        if ($type === 'forum') {
            $f = DB::table('forums')->where('id', $id)->first(['id', 'name', 'slug', 'parent_id', 'category_id']);

            return $f ? ['type' => 'forum', 'id' => $id, 'name' => $f->name, 'url' => core_url('forum/' . $f->slug), 'parent_type' => $f->parent_id ? 'forum' : 'category', 'parent_id' => (int) ($f->parent_id ?: $f->category_id)] : null;
        }
        if ($type === 'category' || $type === 'article_category') {
            $c = DB::table('categories')->where('id', $id)->first(['id', 'name', 'is_article_category']);

            return $c ? ['type' => $c->is_article_category ? 'article_category' : 'category', 'id' => $id, 'name' => $c->name, 'url' => core_url('forum'), 'parent_type' => null, 'parent_id' => null] : null;
        }
        if ($type === 'doc_section') {
            $d = DB::table('doc_sections')->where('id', $id)->first(['id', 'title']);

            return $d ? ['type' => 'doc_section', 'id' => $id, 'name' => $d->title, 'url' => core_url('documentation'), 'parent_type' => null, 'parent_id' => null] : null;
        }
        if ($type === 'topic_type' && isset(SeoForumMeta::TOPIC_TYPES[$id])) {
            return ['type' => 'topic_type', 'id' => $id, 'name' => lang('seopro.topic_type_' . SeoForumMeta::TOPIC_TYPES[$id]), 'url' => '', 'parent_type' => null, 'parent_id' => null];
        }

        return null;
    }

    public function forums(): string
    {
        $this->need('seo.edit_content');
        $meta = [];
        foreach (SeoForumMeta::query()->get() as $m) {
            $meta[$m->target_type . ':' . $m->target_id] = $m;
        }
        $forums = DB::table('forums')->orderBy('sort_order')->orderBy('id')->get(['id', 'category_id', 'parent_id', 'name', 'topic_count', 'indexing_mode']);
        $cats = DB::table('categories')->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'is_article_category']);
        $tree = [];
        foreach ($cats as $c) {
            $tt = $c->is_article_category ? 'article_category' : 'category';
            $rows = [];
            $own = $forums->where('category_id', $c->id)->whereNull('parent_id');
            foreach ($own as $f) {
                $rows[] = ['level' => 0, 'type' => 'forum', 'id' => (int) $f->id, 'name' => $f->name, 'count' => (int) $f->topic_count, 'core_noindex' => (int) $f->indexing_mode === 0];
                foreach ($forums->where('parent_id', $f->id) as $ch) {
                    $rows[] = ['level' => 1, 'type' => 'forum', 'id' => (int) $ch->id, 'name' => $ch->name, 'count' => (int) $ch->topic_count, 'core_noindex' => (int) $ch->indexing_mode === 0];
                }
            }
            $tree[] = ['head' => ['type' => $tt, 'id' => (int) $c->id, 'name' => $c->name, 'article' => (bool) $c->is_article_category], 'rows' => $rows];
        }
        $docs = [];
        try {
            foreach (DB::table('doc_sections')->orderBy('id')->get(['id', 'title']) as $d) {
                $docs[] = ['type' => 'doc_section', 'id' => (int) $d->id, 'name' => $d->title];
            }
        } catch (\Throwable $e) {
        }
        $types = [];
        foreach (SeoForumMeta::TOPIC_TYPES as $id => $slug) {
            $types[] = ['type' => 'topic_type', 'id' => $id, 'name' => lang('seopro.topic_type_' . $slug)];
        }

        return $this->render('forums', 'forums', ['tree' => $tree, 'docs' => $docs, 'types' => $types, 'meta' => $meta, 'canEdit' => true]);
    }

    public function forumForm(string $type, string $id): string
    {
        $this->need('seo.edit_content');
        $t = $this->target($type, (int) $id);
        if (!$t) {
            $this->forbidden();
        }
        $row = SeoForumMeta::query()->where('target_type', $t['type'])->where('target_id', $t['id'])->first() ?? new SeoForumMeta(['inherit_children' => 1, 'is_enabled' => 1]);

        // Devralınan değerler (üst forum + kategori satırlarından), alan başına kaynak adıyla.
        $anc = [];
        if ($t['parent_type']) {
            $pt = $this->target($t['parent_type'] === 'forum' ? 'forum' : 'category', (int) $t['parent_id']);
            if ($pt) {
                $anc[] = [$pt, SeoForumMeta::query()->where('target_type', $pt['type'])->where('target_id', $pt['id'])->first()];
            }
            if ($t['parent_type'] === 'forum') {
                $pf = DB::table('forums')->where('id', $t['parent_id'])->value('category_id');
                $ct = $pf ? $this->target('category', (int) $pf) : null;
                if ($ct) {
                    $anc[] = [$ct, SeoForumMeta::query()->where('target_type', $ct['type'])->where('target_id', $ct['id'])->first()];
                }
            }
        }
        $inherit = [];
        foreach (SeoForumMeta::allFields() as $f) {
            foreach ($anc as [$tg, $r]) {
                if ($r && $r->{$f} !== null && $r->{$f} !== '') {
                    $inherit[$f] = ['value' => (string) $r->{$f}, 'from' => $tg['name']];
                    break;
                }
            }
        }
        $sample = null;
        if ($t['type'] === 'forum') {
            $sample = DB::table('topics')->where('forum_id', $t['id'])->orderByDesc('id')->first(['id', 'title']);
        }

        return $this->render('forum-form', 'forums', [
            't' => $t, 'row' => $row, 'tabs' => FieldSpec::forumTabs($t['type']), 'inherit' => $inherit, 'vars' => VariableEngine::NAMES,
            'sample' => $sample, 'globalTitle' => SeoSettings::get('title_tpl.forum'), 'coreIndexing' => $t['type'] === 'forum' ? (int) DB::table('forums')->where('id', $t['id'])->value('indexing_mode') : null,
            'hreflangText' => $this->hreflangText($row->hreflang),
        ]);
    }

    private function hreflangText(?string $json): string
    {
        $arr = $json ? json_decode($json, true) : [];

        return is_array($arr) ? implode("\n", array_map(fn ($k, $v) => "$k=$v", array_keys($arr), $arr)) : '';
    }

    public function forumSave(string $type, string $id): void
    {
        $u = $this->need('seo.edit_content');
        $t = $this->target($type, (int) $id);
        $back = "forums/{$type}/{$id}";
        $this->csrf($back);
        if (!$t) {
            $this->forbidden();
        }
        [$data, $err] = FieldSpec::collect(FieldSpec::forumTabs($t['type']), $_POST);
        if ($err) {
            $this->flash('error', lang('seopro.err_fields') . ' ' . implode(', ', $err));
            $this->redirect($this->url($back));
        }
        // Yönlendirme döngüsü: bu forumun kendi adresine yönlendirme
        if (!empty($data['redirect_url']) && rtrim((string) parse_url((string) $data['redirect_url'], PHP_URL_PATH), '/') === rtrim((string) parse_url($t['url'], PHP_URL_PATH), '/') && $t['url'] !== '') {
            $this->flash('error', lang('seopro.err_redirect_loop'));
            $this->redirect($this->url($back));
        }
        $data['inherit_children'] = isset($_POST['inherit_children']) ? 1 : 0;
        $data['is_enabled'] = isset($_POST['is_enabled']) ? 1 : 0;
        $data['updated_by'] = $u->id;
        $row = SeoForumMeta::query()->firstOrNew(['target_type' => $t['type'], 'target_id' => $t['id']]);
        $row->fill($data)->save();
        $this->changed();
        $warn = (isset($data['robots_index']) && (int) $data['robots_index'] === 0) || (int) ($data['noindex_topics'] ?? 0) === 1;
        $this->flash('success', lang('seopro.saved'));
        if ($warn) {
            $this->flash('error', lang('seopro.warn_noindex_saved', ['name' => $t['name']]));
        }
        $this->redirect($this->url($back));
    }

    public function forumReset(string $type, string $id): void
    {
        $this->need('seo.edit_content');
        $this->csrf("forums/{$type}/{$id}");
        $t = $this->target($type, (int) $id);
        if ($t) {
            SeoForumMeta::query()->where('target_type', $t['type'])->where('target_id', $t['id'])->delete();
            $this->changed();
        }
        $this->done(lang('seopro.reset_done'), 'forums');
    }

    /** Toplu işlem: seçili hedeflere alan ata / devralmaya sıfırla / şablon uygula / çocuklara kopyala. */
    public function forumsBulk(): void
    {
        $u = $this->need('seo.edit_content');
        $this->csrf('forums');
        $targets = array_values(array_filter((array) ($_POST['t'] ?? []), fn ($x) => preg_match('/^(forum|category|article_category|doc_section|topic_type):\d+$/', (string) $x)));
        $action = (string) ($_POST['action'] ?? '');
        if (!$targets) {
            $this->flash('error', lang('seopro.err_no_selection'));
            $this->redirect($this->url('forums'));
        }
        $n = 0;
        foreach (array_slice($targets, 0, 500) as $key) {
            [$tt, $id] = explode(':', $key);
            $t = $this->target($tt, (int) $id);
            if (!$t) {
                continue;
            }
            $row = SeoForumMeta::query()->firstOrNew(['target_type' => $t['type'], 'target_id' => $t['id']]);
            $set = [];
            $val = (string) ($_POST['value'] ?? '');
            switch ($action) {
                case 'noindex_topics_on': $set = ['noindex_topics' => 1]; break;
                case 'noindex_topics_off': $set = ['noindex_topics' => 0]; break;
                case 'noindex_topics_inherit': $set = ['noindex_topics' => null]; break;
                case 'robots_noindex': $set = ['robots_index' => 0]; break;
                case 'robots_index': $set = ['robots_index' => 1]; break;
                case 'robots_inherit': $set = ['robots_index' => null]; break;
                case 'sitemap_include': $set = ['sitemap_include' => 1]; break;
                case 'sitemap_exclude': $set = ['sitemap_include' => 0]; break;
                case 'sitemap_inherit': $set = ['sitemap_include' => null]; break;
                case 'priority': $set = ['sitemap_priority' => $val === '' ? null : max(0, min(1, round((float) str_replace(',', '.', $val), 1)))]; break;
                case 'changefreq': $set = ['sitemap_changefreq' => in_array($val, ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'], true) ? $val : null]; break;
                case 'apply_template':
                    $set = ['title_tpl' => SeoSettings::get('title_tpl.forum') ?: '{forum_name}{page_suffix}{sep}{category}{sep}{site_name}',
                        'topic_title_tpl' => SeoSettings::get('title_tpl.topic') ?: '{topic_title}{page_suffix}{sep}{forum_name}{sep}{site_name}'];
                    foreach ($set as $k => $v) {
                        if ($row->{$k} !== null && $row->{$k} !== '') {
                            unset($set[$k]);
                        }
                    }
                    break;
                case 'reset':
                    SeoForumMeta::query()->where('target_type', $t['type'])->where('target_id', $t['id'])->delete();
                    $n++;
                    continue 2;
                case 'copy_children':
                    if ($t['type'] === 'forum') {
                        foreach (DB::table('forums')->where('parent_id', $t['id'])->pluck('id') as $cid) {
                            $c = SeoForumMeta::query()->firstOrNew(['target_type' => 'forum', 'target_id' => (int) $cid]);
                            foreach (SeoForumMeta::allFields() as $f) {
                                $c->{$f} = $row->{$f};
                            }
                            $c->updated_by = $u->id;
                            $c->save();
                        }
                        $n++;
                    }
                    continue 2;
                default:
                    continue 2;
            }
            $row->fill($set);
            $row->updated_by = $u->id;
            $row->save();
            $n++;
        }
        $this->changed();
        $this->done(lang('seopro.bulk_done', ['n' => $n]), 'forums');
    }

    // ------------------------------------------------------------------ İçerik (tek konu / makale / sayfa / üye / statik)

    public function content(): string
    {
        $this->need('seo.edit_content');
        $type = in_array($_GET['type'] ?? '', SeoContentMeta::TYPES, true) ? (string) $_GET['type'] : 'static';
        $q = trim((string) ($_GET['q'] ?? ''));
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $items = [];
        switch ($type) {
            case 'topic':
            case 'article':
                $rows = DB::table('topics')->whereNull('deleted_at')->when($type === 'article', fn ($x) => $x->where('type', 'article'), fn ($x) => $x->whereRaw("COALESCE(type,'topic') <> 'article'"))
                    ->when($q !== '', fn ($x) => $x->where(fn ($y) => $y->where('title', 'like', $like)->orWhere('id', (int) $q)))->orderByDesc('id')->limit(50)->get(['id', 'title']);
                foreach ($rows as $r) {
                    $items[] = ['key' => (string) $r->id, 'name' => $r->title];
                }
                break;
            case 'page':
                foreach (DB::table('pages')->when($q !== '', fn ($x) => $x->where('title', 'like', $like))->orderBy('title')->limit(50)->get(['id', 'title']) as $r) {
                    $items[] = ['key' => (string) $r->id, 'name' => $r->title];
                }
                break;
            case 'user':
                foreach (DB::table('users')->when($q !== '', fn ($x) => $x->where('username', 'like', $like))->orderByDesc('message_count')->limit(50)->get(['id', 'username']) as $r) {
                    $items[] = ['key' => (string) $r->id, 'name' => $r->username];
                }
                break;
            case 'tag':
                foreach (DB::table('tags')->when($q !== '', fn ($x) => $x->where('name', 'like', $like))->orderByDesc('use_count')->limit(50)->get(['id', 'name']) as $r) {
                    $items[] = ['key' => (string) $r->id, 'name' => $r->name];
                }
                break;
            default:
                foreach (SeoContentMeta::STATIC_KEYS as $k) {
                    $items[] = ['key' => $k, 'name' => lang('seopro.static_' . $k)];
                }
                $type = 'static';
        }
        $has = SeoContentMeta::query()->where('content_type', $type)->whereIn('ckey', array_column($items, 'key') ?: ['-'])->pluck('id', 'ckey')->all();

        return $this->render('content', 'content', ['type' => $type, 'q' => $q, 'items' => $items, 'has' => $has, 'types' => SeoContentMeta::TYPES]);
    }

    public function contentForm(string $type, string $key): string
    {
        $this->need('seo.edit_content');
        if (!in_array($type, SeoContentMeta::TYPES, true)) {
            $this->forbidden();
        }
        $row = SeoContentMeta::query()->where('content_type', $type)->where('ckey', $key)->first() ?? new SeoContentMeta(['is_enabled' => 1]);

        return $this->render('content-form', 'content', [
            'type' => $type, 'key' => $key, 'row' => $row, 'tabs' => FieldSpec::contentTabs(), 'vars' => VariableEngine::NAMES,
            'hreflangText' => $this->hreflangText($row->hreflang),
        ]);
    }

    public function contentSave(string $type, string $key): void
    {
        $u = $this->need('seo.edit_content');
        $back = "content/{$type}/{$key}";
        $this->csrf($back);
        if (!in_array($type, SeoContentMeta::TYPES, true) || !preg_match('/^[A-Za-z0-9_\-]{1,100}$/', $key)) {
            $this->forbidden();
        }
        [$data, $err] = FieldSpec::collect(FieldSpec::contentTabs(), $_POST);
        if ($err) {
            $this->flash('error', lang('seopro.err_fields') . ' ' . implode(', ', $err));
            $this->redirect($this->url($back));
        }
        $data['is_enabled'] = isset($_POST['is_enabled']) ? 1 : 0;
        $data['updated_by'] = $u->id;
        SeoContentMeta::query()->firstOrNew(['content_type' => $type, 'ckey' => $key])->fill($data)->save();
        $this->changed();
        $this->done(lang('seopro.saved'), $back);
    }

    // ------------------------------------------------------------------ Sitemap / Robots

    public function sitemap(): string
    {
        $this->need('seo.view_audit');
        $files = [];
        foreach (glob(SitemapService::dir() . '/sitemap-*.xml') ?: [] as $f) {
            $files[] = ['name' => basename($f), 'size' => filesize($f), 'at' => date('Y-m-d H:i', (int) filemtime($f)), 'urls' => substr_count((string) file_get_contents($f), '<loc>')];
        }

        return $this->render('sitemap', 'sitemap', [
            's' => SeoSettings::all(), 'files' => $files, 'indexUrl' => \Plugins\SeoPro\Services\SeoResolver::origin() . core_url('sitemap.xml'),
            'allTypes' => ['forums', 'topics', 'articles', 'docs', 'profiles', 'pages'],
            'types' => array_filter(explode(',', SeoSettings::get('sitemap.types'))),
        ]);
    }

    public function sitemapSave(): void
    {
        $this->need('seo.manage');
        $this->csrf('sitemap');
        if (isset($_POST['rebuild'])) {
            SitemapService::flush();
            $this->done(lang('seopro.sitemap_rebuilt'), 'sitemap');
        }
        SeoSettings::set('sitemap.enabled', isset($_POST['enabled']) ? '1' : '0');
        SeoSettings::set('sitemap.exclude_noindex', isset($_POST['exclude_noindex']) ? '1' : '0');
        SeoSettings::set('sitemap.types', implode(',', array_values(array_intersect((array) ($_POST['types'] ?? []), ['forums', 'topics', 'articles', 'docs', 'profiles', 'pages']))));
        SeoSettings::set('sitemap.ttl', (string) max(60, min(86400, (int) ($_POST['ttl'] ?? 3600))));
        SeoSettings::set('sitemap.per_file', (string) max(500, min(50000, (int) ($_POST['per_file'] ?? 10000))));
        SeoSettings::set('sitemap.topics_min_replies', (string) max(0, min(1000, (int) ($_POST['topics_min_replies'] ?? 0))));
        SeoSettings::set('sitemap.profile_min_posts', (string) max(0, min(1000, (int) ($_POST['profile_min_posts'] ?? 5))));
        foreach (['forums', 'topics', 'articles', 'docs', 'profiles', 'pages'] as $t) {
            $p = round((float) str_replace(',', '.', (string) ($_POST['prio_' . $t] ?? '')), 1);
            SeoSettings::set('sitemap.default_priority.' . $t, ($_POST['prio_' . $t] ?? '') === '' ? '' : (string) max(0, min(1, $p)));
            $cf = (string) ($_POST['freq_' . $t] ?? '');
            SeoSettings::set('sitemap.default_changefreq.' . $t, in_array($cf, ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'], true) ? $cf : '');
        }
        SitemapService::flush();
        $this->done(lang('seopro.saved'), 'sitemap');
    }

    public function robots(): string
    {
        $this->need('seo.view_audit');
        $current = RobotsService::build();
        $test = null;
        if (isset($_GET['test_path'])) {
            $test = RobotsService::test($current, (string) $_GET['test_path'], (string) ($_GET['test_ua'] ?? 'Googlebot')) + ['path' => (string) $_GET['test_path'], 'ua' => (string) ($_GET['test_ua'] ?? 'Googlebot')];
        }

        return $this->render('robots', 'robots', [
            's' => SeoSettings::all(), 'preview' => $current, 'warnings' => RobotsService::validate($current), 'physical' => SeoGuard::physicalRobots(),
            'aiBots' => RobotsService::AI_BOTS, 'test' => $test, 'confirmText' => self::CONFIRM_TEXT,
        ]);
    }

    public function robotsSave(): void
    {
        $this->need('seo.manage');
        $this->csrf('robots');
        $mode = ($_POST['mode'] ?? 'auto') === 'custom' ? 'custom' : 'auto';
        $custom = mb_substr(str_replace("\r", '', (string) ($_POST['custom'] ?? '')), 0, 20000);
        if ($mode === 'custom' && in_array('disallow_all', RobotsService::validate($custom), true) && trim((string) ($_POST['confirm_text'] ?? '')) !== self::CONFIRM_TEXT) {
            $this->flash('error', lang('seopro.err_confirm_noindex', ['text' => self::CONFIRM_TEXT]));
            $this->redirect($this->url('robots'));
        }
        SeoSettings::set('robots_txt_mode', $mode);
        SeoSettings::set('robots_txt_custom', $custom);
        SeoSettings::set('robots_block_ai', isset($_POST['block_ai']) ? '1' : '0');
        SeoSettings::set('robots_crawl_delay', (string) max(0, min(60, (int) ($_POST['crawl_delay'] ?? 0))));
        $this->done(lang('seopro.saved'), 'robots');
    }

    // ------------------------------------------------------------------ Yönlendirmeler / 404

    public function redirects(): string
    {
        $this->need('seo.view_audit');

        return $this->render('redirects', 'redirects', ['rows' => SeoRedirect::query()->orderByDesc('id')->limit(500)->get(), 'codes' => SeoRedirect::CODES]);
    }

    public function redirectAdd(): void
    {
        $u = $this->need('seo.manage');
        $this->csrf('redirects');
        $src = trim((string) ($_POST['source'] ?? ''));
        $tgt = trim((string) ($_POST['target'] ?? ''));
        $type = in_array($_POST['match_type'] ?? '', SeoRedirect::MATCH_TYPES, true) ? (string) $_POST['match_type'] : 'exact';
        $code = (int) ($_POST['code'] ?? 301);
        if ($src === '' || !in_array($code, SeoRedirect::CODES, true)) {
            $this->fail(lang('seopro.err_redirect_invalid'));
        }
        if ($code !== 410 && !RedirectService::safeTarget($tgt)) {
            $this->fail(lang('seopro.err_redirect_target'));
        }
        if ($type === 'regex' && (strlen($src) > 200 || @preg_match('#' . str_replace('#', '\#', $src) . '#u', '/') === false)) {
            $this->fail(lang('seopro.err_redirect_regex'));
        }
        $path = $type === 'regex' ? $src : SeoRedirect::normalize($src);
        if ($type !== 'regex' && ($w = RedirectService::chainWarning($path, $tgt))) {
            if ($w === 'loop') {
                $this->fail(lang('seopro.err_redirect_loop'));
            }
            $this->flash('error', lang('seopro.warn_redirect_chain'));
        }
        SeoRedirect::query()->updateOrCreate(['source_hash' => SeoRedirect::hashOf($path)], [
            'source_path' => $path, 'match_type' => $type, 'target_url' => $code === 410 ? '' : $tgt, 'code' => $code,
            'preserve_query' => isset($_POST['preserve_query']) ? 1 : 0, 'is_active' => 1, 'note' => mb_substr((string) ($_POST['note'] ?? ''), 0, 255), 'created_by' => $u->id,
        ]);
        $this->done(lang('seopro.saved'), 'redirects');
    }

    private function fail(string $msg): never
    {
        $this->flash('error', $msg);
        $this->redirect($_SERVER['HTTP_REFERER'] ?? $this->url());
    }

    public function redirectDelete(string $id): void
    {
        $this->need('seo.manage');
        $this->csrf('redirects');
        SeoRedirect::query()->where('id', (int) $id)->delete();
        $this->done(lang('seopro.deleted'), 'redirects');
    }

    public function redirectToggle(string $id): void
    {
        $this->need('seo.manage');
        $this->csrf('redirects');
        DB::table('seo_redirects')->where('id', (int) $id)->update(['is_active' => DB::raw('1 - is_active')]);
        $this->done(lang('seopro.saved'), 'redirects');
    }

    public function log404(): string
    {
        $this->need('seo.view_audit');
        $sort = ($_GET['sort'] ?? 'hits') === 'new' ? 'last_seen_at' : 'hit_count';
        $q = DB::table('seo_404_log')->where('status', 'open');
        if (isset($_GET['nobots'])) {
            $q->whereColumn('hit_count', '>', 'bot_hits');
        }
        if (isset($_GET['ref'])) {
            $q->whereNotNull('referrer');
        }

        return $this->render('log404', 'log404', ['rows' => $q->orderByDesc($sort)->limit(300)->get(), 'sort' => $sort]);
    }

    public function log404Redirect(string $id): void
    {
        $u = $this->need('seo.manage');
        $this->csrf('404');
        $row = DB::table('seo_404_log')->where('id', (int) $id)->first();
        $tgt = trim((string) ($_POST['target'] ?? ''));
        if ($row && RedirectService::safeTarget($tgt)) {
            $path = SeoRedirect::normalize((string) $row->path);
            $r = SeoRedirect::query()->updateOrCreate(['source_hash' => SeoRedirect::hashOf($path)], ['source_path' => $path, 'match_type' => 'exact', 'target_url' => $tgt, 'code' => 301, 'is_active' => 1, 'created_by' => $u->id]);
            DB::table('seo_404_log')->where('id', $row->id)->update(['status' => 'redirected', 'redirect_id' => $r->id]);
            $this->done(lang('seopro.saved'), '404');
        }
        $this->fail(lang('seopro.err_redirect_target'));
    }

    public function log404Ignore(string $id): void
    {
        $this->need('seo.manage');
        $this->csrf('404');
        DB::table('seo_404_log')->where('id', (int) $id)->update(['status' => 'ignored']);
        $this->done(lang('seopro.saved'), '404');
    }

    public function log404Clear(): void
    {
        $this->need('seo.manage');
        $this->csrf('404');
        DB::table('seo_404_log')->where('last_seen_at', '<', date('Y-m-d H:i:s', time() - 90 * 86400))->orWhere('status', '!=', 'open')->delete();
        $this->done(lang('seopro.deleted'), '404');
    }

    // ------------------------------------------------------------------ Denetim / içe-dışa / araçlar

    public function audit(): string
    {
        $this->need('seo.view_audit');
        $code = preg_replace('/[^a-z_]/', '', (string) ($_GET['issue'] ?? '')) ?? '';
        $q = DB::table('seo_audit_results')->orderBy('score')->orderBy('id');
        if ($code !== '') {
            $q->where('issues', 'like', '%"code":"' . $code . '"%');
        }
        $counts = [];
        foreach (array_keys(AuditService::RULES) as $c) {
            $counts[$c] = (int) DB::table('seo_audit_results')->where('issues', 'like', '%"code":"' . $c . '"%')->count();
        }

        return $this->render('audit', 'audit', [
            'rows' => $q->limit(300)->get(), 'counts' => $counts, 'issue' => $code, 'score' => SeoSettings::get('audit_score', '-'), 'at' => SeoSettings::get('audit_last_run'),
            'total' => (int) DB::table('seo_audit_results')->count(),
        ]);
    }

    public function auditRun(): void
    {
        $this->need('seo.manage');
        $this->csrf('audit');
        @set_time_limit(120);
        $r = AuditService::run();
        $this->done(lang('seopro.audit_done', ['n' => $r['scanned'], 'score' => $r['avg']]), 'audit');
    }

    public function importPage(): string
    {
        $this->need('seo.manage');

        return $this->render('import', 'import', ['columns' => CsvService::columns()]);
    }

    public function export(): string
    {
        $this->need('seo.manage');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="seopro-' . date('Ymd') . '.csv"');
        echo CsvService::export();
        exit;
    }

    public function import(): void
    {
        $u = $this->need('seo.manage');
        $this->csrf('import');
        $f = $_FILES['csv'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            $this->fail(lang('seopro.err_upload'));
        }
        $res = CsvService::import((string) file_get_contents((string) $f['tmp_name']), ($_POST['mode'] ?? 'fill') === 'overwrite' ? 'overwrite' : 'fill', (int) $u->id);
        $this->flash('success', lang('seopro.import_done', ['n' => $res['ok']]));
        if ($res['errors']) {
            $this->flash('error', implode(' | ', array_slice($res['errors'], 0, 10)));
        }
        $this->redirect($this->url('import'));
    }

    public function tools(): string
    {
        $this->need('seo.view_audit');
        $url = trim((string) ($_GET['url'] ?? ''));

        return $this->render('tools', 'tools', [
            'url' => $url, 'check' => $url !== '' ? SeoGuard::liveCheck($url) : null,
            'maxPx' => SeoSettings::int('title_max_px', 580), 'descMax' => SeoSettings::int('desc_max_chars', 160),
        ]);
    }
}
