<?php

declare(strict_types=1);

namespace Plugins\Blog\Controllers;

use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Blog\Models\Comment;
use Plugins\Blog\Models\Post;
use Plugins\Blog\Models\Setting;
use Plugins\Blog\Services\BlogService;

/** Yorum ekleme/silme/moderasyon ve beğeni. */
class CommentController extends BaseBlogController
{
    private function livePost(string $slug): Post
    {
        $post = Post::live()->where('slug', $slug)->first();
        if (!$post) {
            $this->notFound();
        }

        return $post;
    }

    private function postUrl(Post $p, string $hash = ''): string
    {
        return core_url('blog/' . rawurlencode((string) $p->slug)) . $hash;
    }

    public function store(string $slug): void
    {
        $u = $this->requireLogin();
        $post = $this->livePost($slug);
        $back = $this->postUrl($post, '#yorumlar');
        $this->checkCsrf($back);
        if (!Setting::flag('comments_enabled') || !$post->allow_comments || !BlogService::can($u, 'blog.comment')) {
            $this->fail(lang('blog.err_no_comment'), $back);
        }
        $body = trim((string) ($_POST['body'] ?? ''));
        $min = max(1, Setting::int('comment_min_len', 3));
        $max = max(100, min(10000, Setting::int('comment_max_len', 2000)));
        if (mb_strlen($body) < $min || mb_strlen($body) > $max) {
            $this->fail(lang('blog.err_comment_len', ['min' => $min, 'max' => $max]), $back);
        }
        if (!BlogService::isStaff($u) && !BlogService::throttle('cm.' . $u->id, max(1, Setting::int('comments_per_min', 3)), 60)) {
            $this->fail(lang('blog.err_rate'), $back);
        }
        $parent = (int) ($_POST['parent_id'] ?? 0);
        if ($parent) {
            $pc = Comment::query()->where('id', $parent)->where('post_id', $post->id)->where('status', 'approved')->first();
            // Yalnız tek seviye yanıt: yanıta yanıt, üst yoruma bağlanır.
            $parent = $pc ? (int) ($pc->parent_id ?: $pc->id) : 0;
        }
        $mode = Setting::get('comment_approval', 'first');
        $status = 'approved';
        if (!BlogService::isStaff($u)) {
            if ($mode === 'all') {
                $status = 'pending';
            } elseif ($mode === 'first' && !Comment::query()->where('user_id', $u->id)->where('status', 'approved')->exists()) {
                $status = 'pending';
            }
        }
        $c = Comment::query()->create(['post_id' => $post->id, 'user_id' => $u->id, 'parent_id' => $parent ?: null, 'body' => $body, 'status' => $status]);
        BlogService::refreshPost((int) $post->id);
        $this->flash('success', lang($status === 'pending' ? 'blog.comment_pending' : 'blog.comment_added'));
        $this->redirect($this->postUrl($post, $status === 'approved' ? '#c' . $c->id : '#yorumlar'));
    }

    public function destroy(string $id): void
    {
        $u = $this->requireLogin();
        $c = Comment::query()->find((int) $id);
        $post = $c ? Post::query()->find($c->post_id) : null;
        if (!$c || !$post) {
            $this->notFound();
        }
        $back = $this->postUrl($post, '#yorumlar');
        $this->checkCsrf($back);
        if ((int) $c->user_id !== (int) $u->id && !BlogService::isStaff($u)) {
            $this->fail(lang('blog.err_forbidden'), $back);
        }
        Comment::query()->where('parent_id', $c->id)->delete();
        $c->delete();
        BlogService::refreshPost((int) $post->id);
        $this->flash('success', lang('blog.comment_deleted'));
        $this->redirect($back);
    }

    /** Moderatör: onayla / spam. */
    public function decide(string $id): void
    {
        $u = $this->requireLogin();
        $c = Comment::query()->find((int) $id);
        $post = $c ? Post::query()->find($c->post_id) : null;
        if (!$c || !$post || !BlogService::isStaff($u)) {
            $this->notFound();
        }
        $back = $this->postUrl($post, '#yorumlar');
        $this->checkCsrf($back);
        $c->status = ($_POST['decision'] ?? '') === 'spam' ? 'spam' : 'approved';
        $c->save();
        BlogService::refreshPost((int) $post->id);
        $this->redirect($back);
    }

    /** Beğeni aç/kapat; AJAX ise JSON, değilse yönlendirme. */
    public function like(string $slug): void
    {
        $u = $this->requireLogin();
        $post = $this->livePost($slug);
        $back = $this->postUrl($post);
        $ajax = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        if (!core_csrf_valid('blog', (string) ($_POST['_token'] ?? '')) || !Setting::flag('likes_enabled') || !BlogService::can($u, 'blog.comment')) {
            if ($ajax) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['ok' => false]);
                exit;
            }
            $this->fail(lang('blog.err_forbidden'), $back);
        }
        $q = DB::table('blog_likes')->where('post_id', $post->id)->where('user_id', $u->id);
        if ($q->exists()) {
            $q->delete();
            $liked = false;
        } else {
            DB::table('blog_likes')->insertOrIgnore(['post_id' => $post->id, 'user_id' => $u->id, 'created_at' => date('Y-m-d H:i:s')]);
            $liked = true;
        }
        BlogService::refreshPost((int) $post->id);
        $count = (int) DB::table('blog_posts')->where('id', $post->id)->value('like_count');
        if ($ajax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'liked' => $liked, 'count' => $count]);
            exit;
        }
        $this->redirect($back);
    }
}
