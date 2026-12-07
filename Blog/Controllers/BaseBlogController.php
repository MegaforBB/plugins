<?php

declare(strict_types=1);

namespace Plugins\Blog\Controllers;

use App\Controllers\BaseController;
use App\Models\User;
use Plugins\Blog\Models\Post;
use Plugins\Blog\Models\Setting;
use Plugins\Blog\Services\BlogService;
use Plugins\Blog\Services\WidgetService;

abstract class BaseBlogController extends BaseController
{
    protected function me(): ?User
    {
        $u = $this->app->auth()->user();

        return $u instanceof User ? $u : null;
    }

    protected function requireLogin(): User
    {
        $u = $this->me();
        if (!$u) {
            $this->redirect(core_url('login') . '?return=' . rawurlencode((string) ($_SERVER['REQUEST_URI'] ?? '')));
        }

        return $u;
    }

    protected function flash(string $type, string $msg): void
    {
        $this->app->session()->getFlashBag()->add($type, $msg);
    }

    /** Üye formları tek CSRF kimliği kullanır ('blog'). Geçersizse geri döner. */
    protected function checkCsrf(string $back): void
    {
        if (!core_csrf_valid('blog', (string) ($_POST['_token'] ?? ''))) {
            $this->flash('error', lang('common.invalid_csrf'));
            $this->redirect($back);
        }
    }

    protected function fail(string $msg, string $back): never
    {
        $this->flash('error', $msg);
        $this->redirect($back);
    }

    protected function page(string $view, array $data = [], int $status = 200): string
    {
        if ($status !== 200) {
            http_response_code($status);
        }
        $me = $this->me();
        $common = [
            'pageTitle' => Setting::get('blog_title', '') ?: lang('blog.nav_label'),
            'blAssetVer' => AssetController::version(),
            'canWrite' => BlogService::can($me, 'blog.write'),
            'isBlogStaff' => BlogService::isStaff($me),
            'blogTitle' => Setting::get('blog_title', '') ?: lang('blog.nav_label'),
            'bs' => [
                'author' => Setting::flag('show_author'), 'date' => Setting::flag('show_date'), 'reading' => Setting::flag('show_reading'),
                'views' => Setting::flag('show_views'), 'share' => Setting::flag('show_share'), 'rss' => Setting::flag('rss_enabled'),
            ],
        ];

        return $this->layout('@Blog/frontend/' . $view, $data + $common, false);
    }

    protected function notFound(): never
    {
        echo $this->page('error', ['pageTitle' => lang('blog.not_found_title'), 'msg' => lang('blog.not_found')], 404);
        exit;
    }

    /** Sahip (yazma izniyle) veya `blog.moderate` iznine sahip mi. */
    protected function canManage(?User $u, Post $post): bool
    {
        return $u !== null && (BlogService::isStaff($u) || ((int) $u->id === (int) $post->user_id && BlogService::can($u, 'blog.write')));
    }

    protected function widgets(): array
    {
        return WidgetService::build();
    }
}
