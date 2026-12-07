<?php

declare(strict_types=1);

namespace Plugins\Blog\Controllers;

use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Database\Eloquent\Builder;
use Plugins\Blog\Models\Category;
use Plugins\Blog\Models\Comment;
use Plugins\Blog\Models\Post;
use Plugins\Blog\Models\Setting;
use Plugins\Blog\Models\Tag;
use Plugins\Blog\Services\BlogService;

class BlogController extends BaseBlogController
{
    public function disabled(): string
    {
        return $this->page('error', ['pageTitle' => lang('blog.nav_label'), 'msg' => lang('blog.disabled')], 503);
    }

    // ---------- Listeler ----------

    private function postQuery(): Builder
    {
        return Post::live()->with(['user:id,username,avatar_path', 'category:id,name,slug,color', 'tags:id,name,slug']);
    }

    /** Ortak liste sayfası: sayfalama + yan sütun. $ctx: kind, title, desc, base (sayfalama adresi), extra (şablona geçen nesneler). */
    private function listing(Builder $q, array $ctx): string
    {
        $perPage = max(3, min(30, Setting::int('per_page', 10)));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $total = (clone $q)->count();
        $posts = $q->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $hero = null;
        if (($ctx['kind'] ?? '') === 'all' && $page === 1 && Setting::flag('show_hero')) {
            $hero = $posts->firstWhere('is_featured', true);
            if ($hero) {
                $posts = $posts->reject(fn ($p) => $p->id === $hero->id)->values();
            }
        }
        $qs = $ctx['qs'] ?? [];
        unset($qs['page']);

        return $this->page('index', [
            'pageTitle' => $ctx['title'] ?: (Setting::get('blog_title', '') ?: lang('blog.nav_label')),
            'posts' => $posts,
            'hero' => $hero,
            'ctx' => $ctx,
            'qs' => http_build_query($qs),
            'pagination' => ['page' => $page, 'last' => max(1, (int) ceil($total / $perPage)), 'total' => $total],
            'cats' => BlogService::categories(),
            'layoutMode' => Setting::get('layout', 'list') === 'grid' ? 'grid' : 'list',
            'widgets' => $this->widgets(),
            'blog_seo' => [
                'seo_description' => $ctx['desc'] ?? '',
                'canonical_url' => BlogService::origin() . core_url(ltrim((string) ($ctx['path'] ?? 'blog'), '/')) . (($page > 1) ? '?page=' . $page : ''),
            ],
        ]);
    }

    public function index(): string
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $query = $this->postQuery();
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('excerpt', 'like', $like)->orWhere('body', 'like', $like));
        }
        $query->orderByDesc('is_pinned')->orderByDesc('published_at');

        return $this->listing($query, [
            'kind' => $q !== '' ? 'search' : 'all', 'q' => $q, 'path' => 'blog', 'qs' => ['q' => $q],
            'title' => $q !== '' ? lang('blog.search_title', ['q' => $q]) : '',
            'desc' => $q !== '' ? '' : (Setting::get('blog_desc', '') ?: lang('blog.page_desc')),
        ]);
    }

    public function category(string $slug): string
    {
        $cat = Category::query()->where('slug', $slug)->where('is_active', 1)->first();
        if (!$cat) {
            $this->notFound();
        }

        return $this->listing($this->postQuery()->where('category_id', $cat->id)->orderByDesc('is_pinned')->orderByDesc('published_at'), [
            'kind' => 'category', 'category' => $cat, 'path' => 'blog/kategori/' . $cat->slug,
            'title' => $cat->seo_title ?: lang('blog.cat_title', ['name' => $cat->name]),
            'desc' => $cat->seo_desc ?: ($cat->description ?: ''),
        ]);
    }

    public function tag(string $slug): string
    {
        $tag = Tag::query()->where('slug', $slug)->first();
        if (!$tag) {
            $this->notFound();
        }
        $ids = DB::table('blog_post_tag')->where('tag_id', $tag->id)->pluck('post_id');

        return $this->listing($this->postQuery()->whereIn('id', $ids)->orderByDesc('published_at'), [
            'kind' => 'tag', 'tag' => $tag, 'path' => 'blog/etiket/' . $tag->slug,
            'title' => lang('blog.tag_title', ['name' => $tag->name]), 'desc' => '',
        ]);
    }

    public function archive(string $ym): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            $this->notFound();
        }
        $from = $m[1] . '-' . $m[2] . '-01 00:00:00';
        $to = date('Y-m-d H:i:s', strtotime($from . ' +1 month'));
        $label = lang('blog.month_' . (int) $m[2]) . ' ' . $m[1];

        return $this->listing($this->postQuery()->where('published_at', '>=', $from)->where('published_at', '<', $to)->orderByDesc('published_at'), [
            'kind' => 'archive', 'label' => $label, 'path' => 'blog/arsiv/' . $ym,
            'title' => lang('blog.archive_title', ['label' => $label]), 'desc' => '',
        ]);
    }

    public function author(string $username): string
    {
        $a = User::query()->where('username', $username)->first();
        if (!$a) {
            $this->notFound();
        }

        return $this->listing($this->postQuery()->where('user_id', $a->id)->orderByDesc('published_at'), [
            'kind' => 'author', 'author' => $a, 'path' => 'blog/yazar/' . rawurlencode((string) $a->username),
            'title' => lang('blog.author_title', ['name' => $a->username]), 'desc' => '',
        ]);
    }

    // ---------- RSS ----------

    public function feed(): string
    {
        if (!Setting::flag('rss_enabled')) {
            http_response_code(404);

            return '';
        }
        $n = max(5, min(100, Setting::int('rss_items', 20)));
        $full = Setting::flag('rss_full', false);
        $posts = Post::live()->with(['user:id,username', 'category:id,name'])->orderByDesc('published_at')->limit($n)->get();
        $title = Setting::get('blog_title', '') ?: (string) core_config('app.name', 'Blog');
        $x = static fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $o = BlogService::origin();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel>';
        $xml .= '<title>' . $x($title) . '</title><link>' . $x($o . core_url('blog')) . '</link>';
        $xml .= '<description>' . $x(Setting::get('blog_desc', '') ?: lang('blog.page_desc')) . '</description>';
        $xml .= '<atom:link href="' . $x($o . core_url('blog/feed')) . '" rel="self" type="application/rss+xml"/>';
        if ($posts->isNotEmpty()) {
            $xml .= '<lastBuildDate>' . gmdate('D, d M Y H:i:s', (int) $posts->first()->published_at->timestamp) . ' +0000</lastBuildDate>';
        }
        foreach ($posts as $p) {
            $link = $o . core_url('blog/' . rawurlencode((string) $p->slug));
            $xml .= '<item><title>' . $x((string) $p->title) . '</title><link>' . $x($link) . '</link><guid isPermaLink="true">' . $x($link) . '</guid>';
            $xml .= '<pubDate>' . gmdate('D, d M Y H:i:s', (int) $p->published_at->timestamp) . ' +0000</pubDate>';
            if ($p->category) {
                $xml .= '<category>' . $x((string) $p->category->name) . '</category>';
            }
            $xml .= '<dc:creator xmlns:dc="http://purl.org/dc/elements/1.1/">' . $x((string) ($p->user->username ?? '')) . '</dc:creator>';
            $xml .= '<description>' . $x((string) $p->excerpt) . '</description>';
            if ($full) {
                $xml .= '<content:encoded><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', (string) $p->body) . ']]></content:encoded>';
            }
            $xml .= '</item>';
        }
        $xml .= '</channel></rss>';
        header('Content-Type: application/rss+xml; charset=utf-8');
        header('Cache-Control: public, max-age=600');
        echo $xml;

        return '';
    }

    // ---------- Detay ----------

    public function show(string $slug): string
    {
        $post = Post::query()->where('slug', $slug)->first();
        if (!$post) {
            $this->notFound();
        }
        $me = $this->me();
        $manage = $this->canManage($me, $post);
        $live = $post->status === 'published' && $post->deleted_at === null && $post->published_at !== null && !$post->published_at->isFuture();
        if (!$live && !$manage) {
            $this->notFound();
        }
        $post->load(['user:id,username,avatar_path,created_at', 'category:id,name,slug,color', 'tags:id,name,slug']);

        if ($live && !($me && (int) $me->id === (int) $post->user_id)) {
            $s = $this->app->session();
            $seen = (array) $s->get('blog_seen', []);
            if (!in_array((int) $post->id, $seen, true)) {
                DB::table('blog_posts')->where('id', $post->id)->increment('view_count');
                $post->view_count++;
                $seen[] = (int) $post->id;
                $s->set('blog_seen', array_slice($seen, -200));
            }
        }

        [$bodyHtml, $toc] = BlogService::withToc((string) $post->body);
        if (!Setting::flag('show_toc') || count($toc) < (int) max(2, Setting::int('toc_min', 3))) {
            $toc = [];
            $bodyHtml = (string) $post->body;
        }

        $commentsOn = Setting::flag('comments_enabled') && $post->allow_comments;
        $comments = collect();
        $replies = [];
        if ($commentsOn) {
            $cq = Comment::query()->with('user:id,username,avatar_path')->where('post_id', $post->id)
                ->where(function ($w) use ($me) {
                    $w->where('status', 'approved');
                    if ($me) {
                        $w->orWhere(fn ($x) => $x->where('user_id', $me->id)->where('status', 'pending'));
                    }
                })->orderBy('id');
            foreach ($cq->get() as $c) {
                if ($c->parent_id) {
                    $replies[(int) $c->parent_id][] = $c;
                } else {
                    $comments->push($c);
                }
            }
            if (Setting::get('comment_order', 'asc') === 'desc') {
                $comments = $comments->reverse()->values();
            }
        }

        $related = collect();
        $nRel = max(0, min(6, Setting::int('related_count', 3)));
        if ($live && $nRel > 0) {
            $tagIds = $post->tags->pluck('id')->all();
            $rq = Post::live()->with(['category:id,name,slug,color', 'user:id,username'])->where('id', '!=', $post->id);
            $rq->where(function ($w) use ($post, $tagIds) {
                if ($post->category_id) {
                    $w->orWhere('category_id', $post->category_id);
                }
                if ($tagIds) {
                    $w->orWhereIn('id', DB::table('blog_post_tag')->whereIn('tag_id', $tagIds)->select('post_id'));
                }
            });
            $related = $rq->orderByDesc('published_at')->limit($nRel)->get();
        }
        $prev = $next = null;
        if ($live) {
            $prev = Post::live()->where('published_at', '<', $post->published_at)->orderByDesc('published_at')->first(['id', 'slug', 'title']);
            $next = Post::live()->where('published_at', '>', $post->published_at)->orderBy('published_at')->first(['id', 'slug', 'title']);
        }
        $liked = $me ? DB::table('blog_likes')->where('post_id', $post->id)->where('user_id', $me->id)->exists() : false;

        if ($post->noindex || !$live) {
            header('X-Robots-Tag: noindex, follow');
        }

        return $this->page('show', [
            'pageTitle' => $post->seo_title ?: $post->title,
            'post' => $post,
            'bodyHtml' => $bodyHtml,
            'toc' => $toc,
            'live' => $live,
            'manage' => $manage,
            'comments' => $comments,
            'replies' => $replies,
            'commentsOn' => $commentsOn,
            'canComment' => $me !== null && BlogService::can($me, 'blog.comment'),
            'related' => $related,
            'prev' => $prev,
            'next' => $next,
            'liked' => $liked,
            'likesOn' => Setting::flag('likes_enabled'),
            'widgets' => $this->widgets(),
            'blog_seo' => $this->seoFor($post),
        ]);
    }

    /** @return array<string,string> */
    private function seoFor(Post $post): array
    {
        $o = BlogService::origin();
        $url = $o . core_url('blog/' . rawurlencode((string) $post->slug));
        $desc = $post->seo_desc ?: ($post->excerpt ?: BlogService::excerptFrom((string) $post->body, 160));
        $img = $post->cover_path ? (str_starts_with((string) asset_url($post->cover_path), 'http') ? (string) asset_url($post->cover_path) : $o . asset_url($post->cover_path)) : '';
        $schema = [
            '@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => mb_substr((string) $post->title, 0, 110),
            'description' => $desc, 'mainEntityOfPage' => $url, 'url' => $url,
            'datePublished' => $post->published_at?->toIso8601String(), 'dateModified' => ($post->updated_at ?? $post->published_at)?->toIso8601String(),
            'author' => ['@type' => 'Person', 'name' => (string) ($post->user->username ?? '')],
            'publisher' => ['@type' => 'Organization', 'name' => (string) core_config('app.name', '')],
        ];
        if ($img !== '') {
            $schema['image'] = [$img];
        }
        if ($post->category) {
            $schema['articleSection'] = (string) $post->category->name;
        }
        if ($post->tags->isNotEmpty()) {
            $schema['keywords'] = $post->tags->pluck('name')->implode(', ');
        }

        return [
            'seo_description' => $desc,
            'canonical_url' => $url,
            'og_type' => 'article',
            'og_title' => (string) ($post->seo_title ?: $post->title),
            'og_description' => $desc,
            'og_image' => $img,
            'schema_json' => str_replace('</', '<\/', (string) json_encode(array_filter($schema, fn ($v) => $v !== null && $v !== ''), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        ];
    }

    // ---------- Yazma ----------

    private function needWrite(): User
    {
        $u = $this->requireLogin();
        if (!BlogService::can($u, 'blog.write')) {
            $this->fail(lang('blog.err_no_write'), core_url('blog'));
        }

        return $u;
    }

    private function old(): array
    {
        $s = $this->app->session();
        $old = $s->get('blog_old', []);
        $s->remove('blog_old');

        return is_array($old) ? $old : [];
    }

    private function formData(?Post $post, User $u): array
    {
        return [
            'post' => $post,
            'old' => $this->old(),
            'categories' => BlogService::categories(),
            'tagsText' => $post ? $post->tags->pluck('name')->implode(', ') : '',
            'canPublish' => BlogService::can($u, 'blog.publish') || BlogService::isStaff($u),
            'isBlogStaff' => BlogService::isStaff($u),
            'maxCoverMb' => max(1, Setting::int('max_cover_mb', 3)),
            'widgets' => [],
        ];
    }

    public function create(): string
    {
        $u = $this->needWrite();

        return $this->page('form', $this->formData(null, $u) + ['pageTitle' => lang('blog.write_title'), 'mode' => 'create']);
    }

    public function edit(string $slug): string
    {
        $u = $this->requireLogin();
        $post = $this->managePost($slug, $u);
        $post->load('tags');

        return $this->page('form', $this->formData($post, $u) + ['pageTitle' => lang('blog.edit_title'), 'mode' => 'edit']);
    }

    private function managePost(string $slug, User $u): Post
    {
        $post = Post::query()->where('slug', $slug)->whereNull('deleted_at')->first();
        if (!$post || !$this->canManage($u, $post)) {
            $this->notFound();
        }

        return $post;
    }

    /** @return array{0:array,1:list<string>,2:list<string>} [veri, etiketler, hatalar] */
    private function collect(array $p, User $u, string $action): array
    {
        $err = [];
        $title = trim((string) ($p['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 180) {
            $err[] = lang('blog.err_title');
        }
        $body = BlogService::cleanHtml((string) ($p['body'] ?? ''));
        $plainLen = mb_strlen(BlogService::plain($body));
        if ($action !== 'draft' && $plainLen < max(0, Setting::int('min_body', 50))) {
            $err[] = lang('blog.err_body', ['n' => max(0, Setting::int('min_body', 50))]);
        }
        $catId = (int) ($p['category_id'] ?? 0);
        if ($catId && !Category::query()->where('id', $catId)->where('is_active', 1)->exists()) {
            $catId = 0;
        }
        if (!$catId && $action !== 'draft' && BlogService::categories()->isNotEmpty()) {
            $err[] = lang('blog.err_category');
        }
        $excerpt = trim(strip_tags((string) ($p['excerpt'] ?? '')));
        $excerpt = $excerpt !== '' ? mb_substr($excerpt, 0, 400) : BlogService::excerptFrom($body, max(80, min(400, Setting::int('excerpt_len', 200))));

        $data = [
            'title' => $title,
            'category_id' => $catId ?: null,
            'excerpt' => $excerpt,
            'body' => $body,
            'reading_min' => BlogService::readingMinutes($body),
            'cover_alt' => mb_substr(trim(strip_tags((string) ($p['cover_alt'] ?? ''))), 0, 160) ?: null,
            'seo_title' => mb_substr(trim(strip_tags((string) ($p['seo_title'] ?? ''))), 0, 160) ?: null,
            'seo_desc' => mb_substr(trim(strip_tags((string) ($p['seo_desc'] ?? ''))), 0, 300) ?: null,
            'noindex' => isset($p['noindex']) ? 1 : 0,
            'allow_comments' => isset($p['allow_comments']) ? 1 : 0,
        ];
        if (BlogService::isStaff($u)) {
            $data['is_featured'] = isset($p['is_featured']) ? 1 : 0;
            $data['is_pinned'] = isset($p['is_pinned']) ? 1 : 0;
        }

        return [$data, BlogService::parseTags((string) ($p['tags'] ?? '')), $err];
    }

    /** Zamanlı yayın alanı ('Y-m-d\TH:i') → 'Y-m-d H:i:s' veya null. */
    private function parseWhen(mixed $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $v)) {
            return null;
        }
        $t = strtotime(str_replace('T', ' ', $v));

        return $t ? date('Y-m-d H:i:00', $t) : null;
    }

    /** Eylem ('draft'|'publish'|'update') ve yetkiye göre durum + yayın zamanı. */
    private function applyStatus(array &$data, ?Post $existing, User $u, string $action, mixed $when): string
    {
        $canPub = BlogService::can($u, 'blog.publish') || BlogService::isStaff($u);
        $status = $existing->status ?? 'draft';
        if ($action === 'draft') {
            $status = 'draft';
        } elseif ($action === 'publish') {
            $status = $canPub ? 'published' : 'pending';
        } elseif ($existing && $existing->status === 'published' && !$canPub && Setting::flag('reapprove_edits', false)) {
            $status = 'pending';
        }
        $data['status'] = $status;
        if ($status === 'published') {
            $at = $canPub ? $this->parseWhen($when) : null;
            $data['published_at'] = $at ?? ($existing && $existing->published_at && $existing->status === 'published' ? $existing->published_at->format('Y-m-d H:i:s') : date('Y-m-d H:i:s'));
        }
        if ($status !== 'rejected') {
            $data['reject_note'] = null;
        }

        return $status;
    }

    private function coverFrom(array $files, array $post, ?Post $existing, array &$data): array
    {
        $errs = [];
        if (!empty($post['remove_cover']) && $existing) {
            $data['cover_path'] = null;
        }
        if (!empty($files['cover']['name'])) {
            $path = BlogService::saveImage($files['cover'], max(1, Setting::int('max_cover_mb', 3)), $e);
            if ($path) {
                $data['cover_path'] = $path;
            } else {
                $errs[] = (string) $e;
            }
        }

        return $errs;
    }

    private function afterSave(Post $post): void
    {
        BlogService::refreshCategoryCounts();
        BlogService::refreshTagCounts();
        $this->app->cache()->delete('blog.enabled');
    }

    private function postUrl(Post $p): string
    {
        return core_url('blog/' . rawurlencode((string) $p->slug));
    }

    private function doneMessage(string $status, ?Post $p = null): string
    {
        return match (true) {
            $status === 'published' && $p && $p->is_scheduled => lang('blog.saved_scheduled', ['at' => $p->published_at->format('d.m.Y H:i')]),
            $status === 'published' => lang('blog.saved_published'),
            $status === 'pending' => lang('blog.saved_pending'),
            default => lang('blog.saved_draft'),
        };
    }

    public function store(): void
    {
        $u = $this->needWrite();
        $this->checkCsrf(core_url('blog/yaz'));
        if (!BlogService::isStaff($u) && !BlogService::throttle('post.' . $u->id, Setting::int('posts_per_day', 5), 86400)) {
            $this->fail(lang('blog.err_rate'), core_url('blog/yazilarim'));
        }
        $action = in_array($_POST['action'] ?? '', ['draft', 'publish'], true) ? (string) $_POST['action'] : 'draft';
        [$data, $tags, $err] = $this->collect($_POST, $u, $action);
        $err = array_merge($err, $this->coverFrom($_FILES, $_POST, null, $data));
        if ($err) {
            $this->app->session()->set('blog_old', $_POST);
            $this->fail(implode(' ', $err), core_url('blog/yaz'));
        }
        $status = $this->applyStatus($data, null, $u, $action, $_POST['publish_at'] ?? '');
        $data['user_id'] = $u->id;
        $data['slug'] = BlogService::uniqueSlug($data['title']);
        $post = Post::query()->create($data);
        BlogService::syncTags($post, $tags);
        $this->afterSave($post);
        $this->flash('success', $this->doneMessage($status, $post->fresh()));
        $this->redirect($status === 'published' ? $this->postUrl($post) : core_url('blog/' . rawurlencode($post->slug) . '/duzenle'));
    }

    public function update(string $slug): void
    {
        $u = $this->requireLogin();
        $post = $this->managePost($slug, $u);
        $back = core_url('blog/' . rawurlencode((string) $post->slug) . '/duzenle');
        $this->checkCsrf($back);
        $action = in_array($_POST['action'] ?? '', ['draft', 'publish', 'update'], true) ? (string) $_POST['action'] : 'update';
        [$data, $tags, $err] = $this->collect($_POST, $u, $action === 'update' && $post->status === 'draft' ? 'draft' : $action);
        $err = array_merge($err, $this->coverFrom($_FILES, $_POST, $post, $data));
        if ($err) {
            $this->app->session()->set('blog_old', $_POST);
            $this->fail(implode(' ', $err), $back);
        }
        if ($data['title'] !== $post->title && $post->status !== 'published' && Setting::flag('slug_follow_title', true)) {
            $data['slug'] = BlogService::uniqueSlug($data['title'], (int) $post->id);
        }
        $status = $this->applyStatus($data, $post, $u, $action, $_POST['publish_at'] ?? '');
        $post->fill($data)->save();
        BlogService::syncTags($post, $tags);
        $this->afterSave($post);
        $post = $post->fresh();
        $this->flash('success', $this->doneMessage($status, $post));
        $this->redirect($status === 'published' ? $this->postUrl($post) : core_url('blog/' . rawurlencode($post->slug) . '/duzenle'));
    }

    /** Taslağı listeden hızlıca yayına/onaya gönderir. */
    public function submit(string $slug): void
    {
        $u = $this->requireLogin();
        $post = $this->managePost($slug, $u);
        $this->checkCsrf(core_url('blog/yazilarim'));
        $plain = mb_strlen(BlogService::plain((string) $post->body));
        if ($plain < max(0, Setting::int('min_body', 50)) || !$post->category_id && BlogService::categories()->isNotEmpty()) {
            $this->fail(lang('blog.err_incomplete'), core_url('blog/' . rawurlencode((string) $post->slug) . '/duzenle'));
        }
        $data = [];
        $status = $this->applyStatus($data, $post, $u, 'publish', '');
        $post->fill($data)->save();
        $this->afterSave($post);
        $this->flash('success', $this->doneMessage($status, $post->fresh()));
        $this->redirect(core_url('blog/yazilarim'));
    }

    public function destroy(string $slug): void
    {
        $u = $this->requireLogin();
        $post = $this->managePost($slug, $u);
        $this->checkCsrf(core_url('blog/yazilarim'));
        $post->forceFill(['deleted_at' => date('Y-m-d H:i:s')])->save();
        $this->afterSave($post);
        $this->flash('success', lang('blog.deleted'));
        $this->redirect(core_url('blog/yazilarim'));
    }

    public function mine(): string
    {
        $u = $this->requireLogin();
        $posts = Post::query()->with('category:id,name')->where('user_id', $u->id)->whereNull('deleted_at')->orderByDesc('updated_at')->limit(200)->get();

        return $this->page('mine', ['pageTitle' => lang('blog.mine_title'), 'posts' => $posts, 'widgets' => [], 'canPublish' => BlogService::can($u, 'blog.publish') || BlogService::isStaff($u)]);
    }
}
