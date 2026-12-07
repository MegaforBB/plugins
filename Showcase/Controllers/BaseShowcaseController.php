<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers;

use App\Controllers\BaseController;
use App\Models\User;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Services\ShowcaseService;

abstract class BaseShowcaseController extends BaseController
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

    /** Üye formları tek CSRF kimliği kullanır ('showcase'). Geçersizse geri döner. */
    protected function checkCsrf(string $back): void
    {
        if (!core_csrf_valid('showcase', (string) ($_POST['_token'] ?? ''))) {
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

        // withSidebar=false: çekirdeğin son/popüler konu widget'ları bu sayfalarda boş kalıyordu; yerine Vitrin widget'ları (WidgetService) gelir.
        return $this->layout('@Showcase/frontend/' . $view, $data + ['pageTitle' => lang('showcase.nav_label'), 'scAssetVer' => AssetController::version()], false);
    }

    protected function notFound(): never
    {
        echo $this->page('error', ['pageTitle' => lang('showcase.not_found_title'), 'msg' => lang('showcase.not_found')], 404);
        exit;
    }

    /** Sahip veya `showcase.moderate` iznine sahip mi. */
    protected function canManage(?User $u, Item $item): bool
    {
        return $u !== null && ((int) $u->id === (int) $item->user_id || ShowcaseService::isStaff($u));
    }

    /** Herkese açık görünüm: yayında değilse yalnız sahip/personel görür; aksi halde 404 (varlık sızdırılmaz). */
    protected function visibleItem(string $slug): Item
    {
        $item = Item::query()->where('slug', $slug)->first();
        if (!$item) {
            $this->notFound();
        }
        $u = $this->me();
        $public = $item->status === 'published' && $item->deleted_at === null;
        if (!$public && !($this->canManage($u, $item) && $item->deleted_at === null)) {
            $this->notFound();
        }

        return $item;
    }

    /** Düzenleme/silme gibi işlemler: giriş + sahiplik/personel. */
    protected function manageItem(string $slug): Item
    {
        $u = $this->requireLogin();
        $item = Item::query()->where('slug', $slug)->whereNull('deleted_at')->first();
        if (!$item || !$this->canManage($u, $item)) {
            $this->notFound();
        }

        return $item;
    }

    protected function itemUrl(Item $item, string $suffix = ''): string
    {
        return core_url('vitrin/' . $item->slug . $suffix);
    }

    protected function jsonOrBack(array $json, string $back): void
    {
        if ($this->isAjaxRequest()) {
            $this->json($json);

            return;
        }
        $this->redirect($back);
    }
}
