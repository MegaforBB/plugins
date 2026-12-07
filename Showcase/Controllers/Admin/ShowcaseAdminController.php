<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers\Admin;

use App\Controllers\AdminController;
use Forecor\Core\Str;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Category;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Order;
use Plugins\Showcase\Models\Setting;
use Plugins\Showcase\Models\Version;
use Plugins\Showcase\Services\OrderService;
use Plugins\Showcase\Services\ShowcaseService;

/** Vitrin yönetimi: onay kuyruğu, kaynaklar, kategoriler, ayarlar, siparişler, raporlar. */
class ShowcaseAdminController extends AdminController
{
    private const SETTING_KEYS = [
        'module_enabled', 'require_approval', 'points_enabled', 'manual_enabled', 'external_enabled',
    ];
    private const SETTING_NUMS = [
        'max_file_mb', 'max_cover_mb', 'min_shots', 'max_shots', 'comment_min_len', 'commission_bps',
        'submit_per_day', 'review_per_hour', 'download_per_min', 'per_page',
    ];

    private function url(string $suffix = ''): string
    {
        return core_url(env('ADMIN_PATH', 'admin') . '/vitrin' . ($suffix !== '' ? '/' . ltrim($suffix, '/') : ''));
    }

    /** Okuma ekranları moderate, yönetim ekranları manage izni ister (yönetici her ikisine sahiptir). */
    private function need(string $perm): \App\Models\User
    {
        $u = $this->app->auth()->user();
        if (!ShowcaseService::can($u, $perm)) {
            $this->forbidden();
        }

        return $u;
    }

    private function csrf(string $back): void
    {
        if (!core_csrf_valid('showcase_admin', (string) ($_POST['_token'] ?? ''))) {
            $this->app->session()->getFlashBag()->add('error', lang('common.invalid_csrf'));
            $this->redirect($this->url($back));
        }
    }

    private function ok(string $msg, string $back = ''): void
    {
        $this->app->session()->getFlashBag()->add('success', $msg);
        $this->redirect($this->url($back));
    }

    private function render(string $view, array $data = []): string
    {
        return $this->view('@Showcase/admin/' . $view, $data + ['pageTitle' => lang('showcase.admin_title')]);
    }

    // ---------- Kuyruk / kaynaklar ----------

    public function index(): string
    {
        $this->need('showcase.moderate');
        $status = in_array($_GET['status'] ?? '', ['draft', 'pending', 'published', 'rejected', 'archived'], true) ? (string) $_GET['status'] : '';
        $q = Item::query()->with('user:id,username')->whereNull('deleted_at')->orderByDesc('id');
        if ($status !== '') {
            $q->where('status', $status);
        }

        return $this->render('index', [
            'tab' => 'items',
            'status' => $status,
            'items' => $q->limit(200)->get(),
            'pendingCount' => Item::query()->where('status', 'pending')->whereNull('deleted_at')->count(),
            'pendingVersions' => Version::query()->where('status', 'pending')
                ->whereIn('item_id', Item::query()->where('status', 'published')->whereNull('deleted_at')->select('id'))
                ->orderBy('id')->get()->each(fn ($v) => $v->item = Item::query()->find($v->item_id)),
        ]);
    }

    public function approve(string $id): void
    {
        $u = $this->need('showcase.moderate');
        $this->csrf('');
        $item = Item::query()->whereNull('deleted_at')->find((int) $id);
        if ($item) {
            ShowcaseService::publishItem($item, $u);
            ShowcaseService::notify((int) $item->user_id, 'showcase_approved', $item, $u, ['message' => lang('showcase.n_approved', ['title' => $item->title])]);
        }
        $this->ok(lang('showcase.admin_approved'));
    }

    public function reject(string $id): void
    {
        $u = $this->need('showcase.moderate');
        $this->csrf('');
        $reason = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 500);
        $item = Item::query()->whereNull('deleted_at')->find((int) $id);
        if ($item && $reason !== '') {
            $item->forceFill(['status' => 'rejected', 'reject_reason' => $reason])->save();
            ShowcaseService::notify((int) $item->user_id, 'showcase_rejected', $item, $u, ['message' => lang('showcase.n_rejected', ['title' => $item->title, 'reason' => $reason])]);
            $this->ok(lang('showcase.admin_rejected'));
        }
        $this->ok(lang('showcase.admin_reason_required'));
    }

    public function decideVersion(string $id): void
    {
        $this->need('showcase.moderate');
        $this->csrf('');
        $v = Version::query()->where('status', 'pending')->find((int) $id);
        if ($v) {
            $approve = ($_POST['decision'] ?? '') === 'approve';
            if ($approve) {
                $v->forceFill(['status' => 'published'])->save();
                ShowcaseService::refreshLatestVersion((int) $v->item_id);
            } else {
                @unlink(ShowcaseService::filesDir() . '/' . basename((string) $v->file_stored));
                $v->forceFill(['status' => 'rejected'])->save();
            }
            if ($item = Item::query()->find($v->item_id)) {
                ShowcaseService::notify((int) $item->user_id, $approve ? 'showcase_version_approved' : 'showcase_version_rejected', $item, null, [
                    'message' => lang($approve ? 'showcase.n_ver_ok' : 'showcase.n_ver_no', ['title' => $item->title, 'version' => $v->version]),
                ]);
            }
        }
        $this->ok(lang('showcase.admin_approved'));
    }

    public function feature(string $id): void
    {
        $this->need('showcase.moderate');
        $this->csrf('');
        $item = Item::query()->find((int) $id);
        if ($item) {
            $item->is_featured = !$item->is_featured;
            $item->save();
        }
        $this->redirect($this->url());
    }

    public function destroy(string $id): void
    {
        $this->need('showcase.manage');
        $this->csrf('');
        Item::query()->where('id', (int) $id)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $this->ok(lang('showcase.deleted'));
    }

    // ---------- Kategoriler ----------

    public function categories(): string
    {
        $this->need('showcase.manage');

        return $this->render('categories', ['tab' => 'categories', 'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get()]);
    }

    private function catData(): ?array
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            return null;
        }
        $type = $_POST['type'] ?? '';

        return [
            'name' => mb_substr($name, 0, 120),
            'type' => isset(Item::TYPES[$type]) ? $type : null,
            'icon' => mb_substr(preg_replace('/[^a-z0-9\- ]/i', '', (string) ($_POST['icon'] ?? '')) ?? '', 0, 60) ?: null,
            'sort_order' => (int) ($_POST['sort_order'] ?? 0),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
    }

    public function categoryStore(): void
    {
        $this->need('showcase.manage');
        $this->csrf('categories');
        if ($d = $this->catData()) {
            $base = Str::slug($d['name']) ?: 'kategori';
            $slug = $base;
            for ($i = 2; Category::query()->where('slug', $slug)->exists(); $i++) {
                $slug = $base . '-' . $i;
            }
            Category::query()->create($d + ['slug' => $slug]);
        }
        $this->redirect($this->url('categories'));
    }

    public function categoryUpdate(string $id): void
    {
        $this->need('showcase.manage');
        $this->csrf('categories');
        if (($d = $this->catData()) && ($c = Category::query()->find((int) $id))) {
            $c->fill($d)->save();
        }
        $this->redirect($this->url('categories'));
    }

    public function categoryDelete(string $id): void
    {
        $this->need('showcase.manage');
        $this->csrf('categories');
        if (!Item::query()->where('category_id', (int) $id)->exists()) {
            Category::query()->where('id', (int) $id)->delete();
        } else {
            $this->app->session()->getFlashBag()->add('error', lang('showcase.admin_cat_in_use'));
        }
        $this->redirect($this->url('categories'));
    }

    // ---------- Ayarlar ----------

    public function settings(): string
    {
        $this->need('showcase.manage');

        return $this->render('settings', [
            'tab' => 'settings',
            's' => Setting::every(),
            'phpUpload' => ini_get('upload_max_filesize'),
            'phpPost' => ini_get('post_max_size'),
            'wcfg' => \Plugins\Showcase\Services\WidgetService::config(),
        ]);
    }

    public function settingsSave(): void
    {
        $this->need('showcase.manage');
        $this->csrf('settings');
        foreach (self::SETTING_KEYS as $k) {
            Setting::set($k, isset($_POST[$k]) ? '1' : '0');
        }
        foreach (self::SETTING_NUMS as $k) {
            $max = $k === 'commission_bps' ? 10000 : 1000;
            Setting::set($k, (string) max(0, min($max, (int) ($_POST[$k] ?? 0))));
        }
        // Yan widget'lar: açık/kapalı, madde sayısı, sıra; ve varsayılan sekme.
        foreach (\Plugins\Showcase\Services\WidgetService::DEFS as $k => $d) {
            Setting::set('w_' . $k . '_on', isset($_POST['w_' . $k . '_on']) ? '1' : '0');
            Setting::set('w_' . $k . '_n', (string) max(1, min(20, (int) ($_POST['w_' . $k . '_n'] ?? $d[1]))));
            Setting::set('w_' . $k . '_o', (string) max(0, min(999, (int) ($_POST['w_' . $k . '_o'] ?? $d[2]))));
        }
        Setting::set('default_tab', in_array($_POST['default_tab'] ?? '', ['plugin', 'theme', 'core'], true) ? (string) $_POST['default_tab'] : 'plugin');
        $this->app->cache()->delete('showcase.enabled');
        $this->ok(lang('showcase.saved'), 'settings');
    }

    // ---------- Siparişler / raporlar ----------

    public function orders(): string
    {
        $this->need('showcase.manage');

        return $this->render('orders', [
            'tab' => 'orders',
            'orders' => Order::query()->with(['item:id,title,slug', 'buyer:id,username'])->orderByDesc('id')->limit(200)->get(),
        ]);
    }

    public function refund(string $id): void
    {
        $this->need('showcase.manage');
        $this->csrf('orders');
        $o = Order::query()->find((int) $id);
        $this->ok($o && OrderService::refund($o) ? lang('showcase.admin_refunded') : lang('showcase.buy_err_db'), 'orders');
    }

    public function reports(): string
    {
        $this->need('showcase.moderate');

        return $this->render('reports', [
            'tab' => 'reports',
            'reports' => DB::table('showcase_reports as r')
                ->join('showcase_items as i', 'i.id', '=', 'r.item_id')
                ->leftJoin('users as u', 'u.id', '=', 'r.reporter_id')
                ->where('r.status', 'pending')->orderBy('r.id')
                ->get(['r.id', 'r.reason', 'r.note', 'r.created_at', 'i.title', 'i.slug', 'i.id as item_id', 'u.username'])->all(),
        ]);
    }

    /** İşlem: dismiss (geçersiz say) veya hide (kaynağı arşive al ve raporu kapat). */
    public function resolveReport(string $id): void
    {
        $u = $this->need('showcase.moderate');
        $this->csrf('reports');
        $r = DB::table('showcase_reports')->where('id', (int) $id)->first();
        if ($r) {
            if (($_POST['action'] ?? '') === 'hide') {
                Item::query()->where('id', $r->item_id)->update(['status' => 'archived']);
            }
            DB::table('showcase_reports')->where('item_id', $r->item_id)->where('status', 'pending')->update([
                'status' => ($_POST['action'] ?? '') === 'hide' ? 'reviewed' : 'dismissed', 'handled_by' => $u->id, 'handled_at' => date('Y-m-d H:i:s'),
            ]);
        }
        $this->redirect($this->url('reports'));
    }
}
