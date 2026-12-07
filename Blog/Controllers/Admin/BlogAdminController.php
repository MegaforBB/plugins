<?php

declare(strict_types=1);

namespace Plugins\Blog\Controllers\Admin;

use App\Controllers\AdminController;
use Forecor\Core\Str;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Blog\Models\Category;
use Plugins\Blog\Models\Comment;
use Plugins\Blog\Models\Post;
use Plugins\Blog\Models\Setting;
use Plugins\Blog\Models\Tag;
use Plugins\Blog\Services\BlogService;
use Plugins\Blog\Services\WidgetService;

/** Blog yönetimi: panel, yazılar, kategoriler, etiketler, yorumlar, ayarlar, araçlar. */
class BlogAdminController extends AdminController
{
    private const BOOLS = [
        'module_enabled', 'show_hero', 'show_toc', 'comments_enabled', 'likes_enabled', 'rss_enabled', 'rss_full', 'reapprove_edits',
        'slug_follow_title', 'show_author', 'show_date', 'show_reading', 'show_views', 'show_share',
    ];
    private const BOOL_DEFAULTS = ['module_enabled' => false, 'rss_full' => false, 'reapprove_edits' => false];
    private const NUMS = [
        'per_page' => [3, 30], 'excerpt_len' => [80, 400], 'related_count' => [0, 6], 'toc_min' => [2, 10], 'min_body' => [0, 5000],
        'max_cover_mb' => [1, 20], 'posts_per_day' => [0, 200], 'comment_min_len' => [1, 100], 'comment_max_len' => [100, 10000],
        'comments_per_min' => [1, 60], 'words_per_min' => [100, 400], 'rss_items' => [5, 100],
    ];

    private function url(string $suffix = ''): string
    {
        return core_url(env('ADMIN_PATH', 'admin') . '/blog' . ($suffix !== '' ? '/' . ltrim($suffix, '/') : ''));
    }

    /** Okuma/moderasyon ekranları moderate, yönetim ekranları manage izni ister (yönetici her ikisine sahiptir). */
    private function need(string $perm): \App\Models\User
    {
        $u = $this->app->auth()->user();
        if (!BlogService::can($u, $perm)) {
            $this->forbidden();
        }

        return $u;
    }

    private function csrf(string $back): void
    {
        if (!core_csrf_valid('blog_admin', (string) ($_POST['_token'] ?? ''))) {
            $this->app->session()->getFlashBag()->add('error', lang('common.invalid_csrf'));
            $this->redirect($this->url($back));
        }
    }

    private function ok(string $msg, string $back = ''): void
    {
        $this->app->session()->getFlashBag()->add('success', $msg);
        $this->redirect($this->url($back));
    }

    private function back(string $fallback): string
    {
        $r = (string) ($_POST['_back'] ?? '');

        return $r !== '' && str_starts_with($r, '/') && !str_starts_with($r, '//') ? $r : $this->url($fallback);
    }

    private function render(string $view, array $data = []): string
    {
        return $this->view('@Blog/admin/' . $view, $data + ['pageTitle' => lang('blog.admin_title')]);
    }

    private function recount(): void
    {
        BlogService::refreshCategoryCounts();
        BlogService::refreshTagCounts();
        $this->app->cache()->delete('blog.enabled');
    }

    // ---------- Panel ----------

    public function dashboard(): string
    {
        $this->need('blog.moderate');
        $now = date('Y-m-d H:i:s');
        $counts = Post::query()->whereNull('deleted_at')->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->all();
        $scheduled = Post::query()->where('status', 'published')->whereNull('deleted_at')->where('published_at', '>', $now)->count();
        $live = Post::live()->count();
        $months = Post::live()->selectRaw("DATE_FORMAT(published_at, '%Y-%m') ym, COUNT(*) c, SUM(view_count) v")->groupBy('ym')->orderByDesc('ym')->limit(6)->get();

        return $this->render('dashboard', [
            'tab' => 'dashboard',
            'stats' => [
                'live' => $live, 'draft' => (int) ($counts['draft'] ?? 0), 'pending' => (int) ($counts['pending'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0),
                'scheduled' => $scheduled, 'trash' => Post::query()->whereNotNull('deleted_at')->count(),
                'views' => (int) Post::live()->sum('view_count'), 'likes' => (int) Post::live()->sum('like_count'),
                'comments' => Comment::query()->where('status', 'approved')->count(), 'comments_pending' => Comment::query()->where('status', 'pending')->count(),
                'categories' => Category::query()->count(), 'tags' => Tag::query()->count(),
            ],
            'top' => Post::live()->orderByDesc('view_count')->limit(5)->get(['id', 'slug', 'title', 'view_count', 'comment_count', 'like_count']),
            'pending' => Post::query()->with('user:id,username')->where('status', 'pending')->whereNull('deleted_at')->orderBy('updated_at')->limit(8)->get(),
            'pendingComments' => Comment::query()->with(['user:id,username', 'post:id,slug,title'])->where('status', 'pending')->orderBy('id')->limit(8)->get(),
            'months' => $months,
            'authors' => DB::table('blog_posts as p')->join('users as u', 'u.id', '=', 'p.user_id')->where('p.status', 'published')->whereNull('p.deleted_at')
                ->selectRaw('u.username, COUNT(*) c, SUM(p.view_count) v')->groupBy('u.id', 'u.username')->orderByDesc('c')->limit(5)->get(),
            'moduleOn' => Setting::enabled(),
        ]);
    }

    // ---------- Yazılar ----------

    public function posts(): string
    {
        $this->need('blog.moderate');
        $status = (string) ($_GET['status'] ?? '');
        $catId = (int) ($_GET['category'] ?? 0);
        $q = trim((string) ($_GET['q'] ?? ''));
        $author = trim((string) ($_GET['author'] ?? ''));
        $sort = in_array($_GET['sort'] ?? '', ['new', 'old', 'views', 'comments', 'likes', 'title'], true) ? (string) $_GET['sort'] : 'new';
        $now = date('Y-m-d H:i:s');

        $query = Post::query()->with(['user:id,username', 'category:id,name,color']);
        match ($status) {
            'trash' => $query->whereNotNull('deleted_at'),
            'scheduled' => $query->whereNull('deleted_at')->where('status', 'published')->where('published_at', '>', $now),
            'published' => $query->whereNull('deleted_at')->where('status', 'published')->where('published_at', '<=', $now),
            'draft', 'pending', 'rejected' => $query->whereNull('deleted_at')->where('status', $status),
            default => $query->whereNull('deleted_at'),
        };
        if ($catId) {
            $query->where('category_id', $catId);
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('slug', 'like', $like));
        }
        if ($author !== '') {
            $query->whereIn('user_id', DB::table('users')->where('username', $author)->select('id'));
        }
        match ($sort) {
            'old' => $query->orderBy('id'),
            'views' => $query->orderByDesc('view_count'),
            'comments' => $query->orderByDesc('comment_count'),
            'likes' => $query->orderByDesc('like_count'),
            'title' => $query->orderBy('title'),
            default => $query->orderByDesc('id'),
        };
        $per = 25;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $total = (clone $query)->count();
        $tabs = [
            '' => Post::query()->whereNull('deleted_at')->count(),
            'published' => Post::live()->count(),
            'scheduled' => Post::query()->whereNull('deleted_at')->where('status', 'published')->where('published_at', '>', $now)->count(),
            'pending' => Post::query()->whereNull('deleted_at')->where('status', 'pending')->count(),
            'draft' => Post::query()->whereNull('deleted_at')->where('status', 'draft')->count(),
            'rejected' => Post::query()->whereNull('deleted_at')->where('status', 'rejected')->count(),
            'trash' => Post::query()->whereNotNull('deleted_at')->count(),
        ];

        return $this->render('posts', [
            'tab' => 'posts',
            'items' => $query->offset(($page - 1) * $per)->limit($per)->get(),
            'status' => $status, 'catId' => $catId, 'q' => $q, 'author' => $author, 'sort' => $sort,
            'tabs' => $tabs,
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(),
            'pagination' => ['page' => $page, 'last' => max(1, (int) ceil($total / $per)), 'total' => $total],
            'qs' => http_build_query(array_filter(['status' => $status, 'category' => $catId ?: '', 'q' => $q, 'author' => $author, 'sort' => $sort === 'new' ? '' : $sort], fn ($v) => $v !== '')),
            'now' => $now,
        ]);
    }

    private function applyAction(Post $p, string $action, ?string $note = null, ?int $catId = null): void
    {
        $now = date('Y-m-d H:i:s');
        switch ($action) {
            case 'publish':
            case 'approve':
                $p->status = 'published';
                $p->reject_note = null;
                if (!$p->published_at) {
                    $p->published_at = $now;
                }
                break;
            case 'unpublish':
                $p->status = 'draft';
                break;
            case 'reject':
                $p->status = 'rejected';
                $p->reject_note = $note !== null && $note !== '' ? mb_substr($note, 0, 300) : null;
                break;
            case 'feature':
                $p->is_featured = true;
                break;
            case 'unfeature':
                $p->is_featured = false;
                break;
            case 'pin':
                $p->is_pinned = true;
                break;
            case 'unpin':
                $p->is_pinned = false;
                break;
            case 'trash':
                $p->deleted_at = $now;
                break;
            case 'restore':
                $p->deleted_at = null;
                break;
            case 'category':
                $p->category_id = $catId ?: null;
                break;
        }
        $p->save();
    }

    public function postsBulk(): void
    {
        $u = $this->need('blog.moderate');
        $this->csrf('posts');
        $back = $this->back('posts');
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
        $action = (string) ($_POST['action'] ?? '');
        $allowed = ['publish', 'unpublish', 'approve', 'reject', 'feature', 'unfeature', 'pin', 'unpin', 'trash', 'restore', 'delete', 'category'];
        if (!$ids || !in_array($action, $allowed, true)) {
            $this->app->session()->getFlashBag()->add('error', lang('blog.bulk_none'));
            $this->redirect($back);
        }
        if (in_array($action, ['delete'], true) && !BlogService::can($u, 'blog.manage')) {
            $this->forbidden();
        }
        $catId = (int) ($_POST['category_id'] ?? 0);
        $note = trim((string) ($_POST['note'] ?? ''));
        $n = 0;
        foreach (Post::query()->whereIn('id', $ids)->get() as $p) {
            if ($action === 'delete') {
                $this->purge($p);
            } else {
                $this->applyAction($p, $action, $note, $catId);
            }
            $n++;
        }
        $this->recount();
        $this->app->session()->getFlashBag()->add('success', lang('blog.bulk_done', ['n' => $n]));
        $this->redirect($back);
    }

    private function purge(Post $p): void
    {
        DB::table('blog_post_tag')->where('post_id', $p->id)->delete();
        DB::table('blog_comments')->where('post_id', $p->id)->delete();
        DB::table('blog_likes')->where('post_id', $p->id)->delete();
        $p->delete();
    }

    public function postToggle(string $id): void
    {
        $this->need('blog.moderate');
        $this->csrf('posts');
        $p = Post::query()->find((int) $id);
        if ($p) {
            $field = ($_POST['field'] ?? '') === 'pin' ? 'is_pinned' : 'is_featured';
            $p->{$field} = !$p->{$field};
            $p->save();
        }
        $this->redirect($this->back('posts'));
    }

    /** Tek yazı: onayla / reddet (gerekçeyle) / çöpe at / geri al / kalıcı sil. */
    public function postStatus(string $id): void
    {
        $u = $this->need('blog.moderate');
        $this->csrf('posts');
        $p = Post::query()->find((int) $id);
        $action = (string) ($_POST['decision'] ?? '');
        if ($p && in_array($action, ['approve', 'reject', 'trash', 'restore', 'unpublish', 'publish', 'delete'], true)) {
            if ($action === 'delete') {
                if (!BlogService::can($u, 'blog.manage')) {
                    $this->forbidden();
                }
                $this->purge($p);
            } else {
                $this->applyAction($p, $action, trim((string) ($_POST['note'] ?? '')));
            }
            $this->recount();
            $this->app->session()->getFlashBag()->add('success', lang('blog.admin_done'));
        }
        $this->redirect($this->back('posts'));
    }

    // ---------- Kategoriler ----------

    public function categories(): string
    {
        $this->need('blog.manage');

        return $this->render('categories', ['tab' => 'categories', 'items' => Category::query()->orderBy('sort_order')->orderBy('name')->get()]);
    }

    private function catFields(array $p, ?Category $existing): ?array
    {
        $name = trim(strip_tags((string) ($p['name'] ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            return null;
        }
        $slug = Str::slug(trim((string) ($p['slug'] ?? '')) ?: $name);
        $slug = mb_substr($slug !== '' ? $slug : 'kategori', 0, 90);
        if (in_array($slug, BlogService::RESERVED, true)) {
            $slug .= '-kat';
        }
        $base = $slug;
        $i = 2;
        while (Category::query()->where('slug', $slug)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
            $slug = $base . '-' . $i++;
        }
        $color = (string) ($p['color'] ?? '');

        return [
            'name' => $name, 'slug' => $slug,
            'description' => mb_substr(trim(strip_tags((string) ($p['description'] ?? ''))), 0, 300),
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#1B5E6B',
            'seo_title' => mb_substr(trim(strip_tags((string) ($p['seo_title'] ?? ''))), 0, 160) ?: null,
            'seo_desc' => mb_substr(trim(strip_tags((string) ($p['seo_desc'] ?? ''))), 0, 300) ?: null,
            'sort_order' => max(0, min(9999, (int) ($p['sort_order'] ?? 0))),
            'is_active' => isset($p['is_active']) ? 1 : 0,
        ];
    }

    public function categoryStore(): void
    {
        $this->need('blog.manage');
        $this->csrf('categories');
        $f = $this->catFields($_POST, null);
        if (!$f) {
            $this->app->session()->getFlashBag()->add('error', lang('blog.err_cat_name'));
            $this->redirect($this->url('categories'));
        }
        Category::query()->create($f);
        $this->ok(lang('blog.saved'), 'categories');
    }

    public function categoryUpdate(string $id): void
    {
        $this->need('blog.manage');
        $this->csrf('categories');
        $c = Category::query()->find((int) $id);
        $f = $c ? $this->catFields($_POST, $c) : null;
        if (!$c || !$f) {
            $this->app->session()->getFlashBag()->add('error', lang('blog.err_cat_name'));
            $this->redirect($this->url('categories'));
        }
        $c->fill($f)->save();
        $this->ok(lang('blog.saved'), 'categories');
    }

    public function categoryDelete(string $id): void
    {
        $this->need('blog.manage');
        $this->csrf('categories');
        $c = Category::query()->find((int) $id);
        if ($c) {
            $to = (int) ($_POST['move_to'] ?? 0);
            if ($to === (int) $c->id || !Category::query()->where('id', $to)->exists()) {
                $to = 0;
            }
            Post::query()->where('category_id', $c->id)->update(['category_id' => $to ?: null]);
            $c->delete();
            $this->recount();
        }
        $this->ok(lang('blog.admin_done'), 'categories');
    }

    // ---------- Etiketler ----------

    public function tags(): string
    {
        $this->need('blog.manage');
        $q = trim((string) ($_GET['q'] ?? ''));
        $query = Tag::query()->when($q !== '', fn ($w) => $w->where('name', 'like', '%' . addcslashes($q, '%_\\') . '%'))->orderByDesc('post_count')->orderBy('name');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $total = (clone $query)->count();

        return $this->render('tags', [
            'tab' => 'tags', 'items' => $query->offset(($page - 1) * 50)->limit(50)->get(), 'q' => $q,
            'unused' => Tag::query()->where('post_count', 0)->count(),
            'pagination' => ['page' => $page, 'last' => max(1, (int) ceil($total / 50)), 'total' => $total],
        ]);
    }

    /** Ad/slug günceller; slug başka etiketle çakışırsa etiketler birleştirilir. */
    public function tagUpdate(string $id): void
    {
        $this->need('blog.manage');
        $this->csrf('tags');
        $t = Tag::query()->find((int) $id);
        $name = trim(strip_tags((string) ($_POST['name'] ?? '')));
        if ($t && mb_strlen($name) >= 2 && mb_strlen($name) <= 60) {
            $slug = mb_substr(Str::slug($name), 0, 70);
            $other = $slug !== '' ? Tag::query()->where('slug', $slug)->where('id', '!=', $t->id)->first() : null;
            if ($other) {
                DB::statement('INSERT IGNORE INTO blog_post_tag (post_id, tag_id) SELECT post_id, ? FROM blog_post_tag WHERE tag_id = ?', [$other->id, $t->id]);
                DB::table('blog_post_tag')->where('tag_id', $t->id)->delete();
                $t->delete();
            } else {
                $t->fill(['name' => $name, 'slug' => $slug ?: $t->slug])->save();
            }
            $this->recount();
        }
        $this->ok(lang('blog.saved'), 'tags');
    }

    public function tagDelete(string $id): void
    {
        $this->need('blog.manage');
        $this->csrf('tags');
        DB::table('blog_post_tag')->where('tag_id', (int) $id)->delete();
        Tag::query()->where('id', (int) $id)->delete();
        $this->ok(lang('blog.admin_done'), 'tags');
    }

    public function tagCleanup(): void
    {
        $this->need('blog.manage');
        $this->csrf('tags');
        BlogService::refreshTagCounts();
        $n = Tag::query()->where('post_count', 0)->count();
        Tag::query()->where('post_count', 0)->delete();
        DB::table('blog_post_tag')->whereNotIn('tag_id', Tag::query()->select('id'))->delete();
        $this->ok(lang('blog.bulk_done', ['n' => $n]), 'tags');
    }

    // ---------- Yorumlar ----------

    public function comments(): string
    {
        $this->need('blog.moderate');
        $status = in_array($_GET['status'] ?? '', ['pending', 'approved', 'spam'], true) ? (string) $_GET['status'] : '';
        $q = trim((string) ($_GET['q'] ?? ''));
        $query = Comment::query()->with(['user:id,username', 'post:id,slug,title'])->orderByDesc('id');
        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($q !== '') {
            $query->where('body', 'like', '%' . addcslashes($q, '%_\\') . '%');
        }
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $total = (clone $query)->count();

        return $this->render('comments', [
            'tab' => 'comments', 'items' => $query->offset(($page - 1) * 30)->limit(30)->get(), 'status' => $status, 'q' => $q,
            'tabs' => Comment::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->all(),
            'pagination' => ['page' => $page, 'last' => max(1, (int) ceil($total / 30)), 'total' => $total],
            'qs' => http_build_query(array_filter(['status' => $status, 'q' => $q])),
        ]);
    }

    public function commentsBulk(): void
    {
        $this->need('blog.moderate');
        $this->csrf('comments');
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
        $action = (string) ($_POST['action'] ?? '');
        if ($ids && in_array($action, ['approve', 'spam', 'delete'], true)) {
            $postIds = Comment::query()->whereIn('id', $ids)->pluck('post_id')->unique()->all();
            if ($action === 'delete') {
                Comment::query()->whereIn('parent_id', $ids)->delete();
                Comment::query()->whereIn('id', $ids)->delete();
            } else {
                Comment::query()->whereIn('id', $ids)->update(['status' => $action === 'spam' ? 'spam' : 'approved']);
            }
            foreach ($postIds as $pid) {
                BlogService::refreshPost((int) $pid);
            }
            $this->app->session()->getFlashBag()->add('success', lang('blog.bulk_done', ['n' => count($ids)]));
        }
        $this->redirect($this->back('comments'));
    }

    // ---------- Ayarlar / araçlar ----------

    public function settings(): string
    {
        $this->need('blog.manage');

        return $this->render('settings', ['tab' => 'settings', 's' => Setting::every(), 'wcfg' => WidgetService::config(), 'bools' => self::BOOLS, 'bd' => self::BOOL_DEFAULTS, 'nums' => self::NUMS]);
    }

    public function settingsSave(): void
    {
        $this->need('blog.manage');
        $this->csrf('settings');
        foreach (self::BOOLS as $k) {
            Setting::set($k, isset($_POST[$k]) ? '1' : '0');
        }
        foreach (self::NUMS as $k => [$min, $max]) {
            Setting::set($k, (string) max($min, min($max, (int) ($_POST[$k] ?? $min))));
        }
        Setting::set('blog_title', mb_substr(trim(strip_tags((string) ($_POST['blog_title'] ?? ''))), 0, 80));
        Setting::set('blog_desc', mb_substr(trim(strip_tags((string) ($_POST['blog_desc'] ?? ''))), 0, 300));
        Setting::set('layout', ($_POST['layout'] ?? '') === 'grid' ? 'grid' : 'list');
        Setting::set('comment_approval', in_array($_POST['comment_approval'] ?? '', ['none', 'first', 'all'], true) ? (string) $_POST['comment_approval'] : 'first');
        Setting::set('comment_order', ($_POST['comment_order'] ?? '') === 'desc' ? 'desc' : 'asc');
        foreach (WidgetService::DEFS as $k => $d) {
            Setting::set('w_' . $k . '_on', isset($_POST['w_' . $k . '_on']) ? '1' : '0');
            Setting::set('w_' . $k . '_n', (string) max(0, min(30, (int) ($_POST['w_' . $k . '_n'] ?? $d[1]))));
            Setting::set('w_' . $k . '_o', (string) max(0, min(999, (int) ($_POST['w_' . $k . '_o'] ?? $d[2]))));
        }
        $this->app->cache()->delete('blog.enabled');
        // Modül ilk kez açıldığında 5 başlangıç yazısı bir defa eklenir.
        $seeded = isset($_POST['module_enabled']) ? \Plugins\Blog\Services\SeedService::runOnce() : 0;
        if ($seeded > 0) {
            $this->recount();
            $this->app->session()->getFlashBag()->add('success', lang('blog.seeded', ['n' => $seeded]));
        }
        $this->ok(lang('blog.saved'), 'settings');
    }

    public function tools(): void
    {
        $this->need('blog.manage');
        $this->csrf('settings');
        $do = (string) ($_POST['do'] ?? '');
        if ($do === 'recount') {
            BlogService::refreshAll();
            $msg = lang('blog.tool_recounted');
        } elseif ($do === 'purge_trash') {
            $days = max(0, min(365, (int) ($_POST['days'] ?? 30)));
            $cut = date('Y-m-d H:i:s', time() - $days * 86400);
            $n = 0;
            foreach (Post::query()->whereNotNull('deleted_at')->where('deleted_at', '<=', $cut)->get() as $p) {
                $this->purge($p);
                $n++;
            }
            $this->recount();
            $msg = lang('blog.bulk_done', ['n' => $n]);
        } elseif ($do === 'purge_spam') {
            $n = Comment::query()->where('status', 'spam')->count();
            Comment::query()->where('status', 'spam')->delete();
            $msg = lang('blog.bulk_done', ['n' => $n]);
        } else {
            $msg = lang('blog.admin_done');
        }
        $this->ok($msg, 'settings');
    }
}
