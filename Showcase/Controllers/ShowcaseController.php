<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers;

use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Category;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Order;
use Plugins\Showcase\Models\Reaction;
use Plugins\Showcase\Models\Review;
use Plugins\Showcase\Models\Screenshot;
use Plugins\Showcase\Models\Setting;
use Plugins\Showcase\Services\ShowcaseGate;
use Plugins\Showcase\Services\ShowcaseService;
use Plugins\Showcase\Services\WidgetService;

class ShowcaseController extends BaseShowcaseController
{
    public function disabled(): string
    {
        return $this->page('error', ['pageTitle' => lang('showcase.nav_label'), 'msg' => lang('showcase.disabled')], 503);
    }

    // ---------- Liste ----------

    public function index(): string
    {
        // Her tür ayrı sekmedir (Tümü yok); sekme verilmezse ayardaki varsayılan sekme açılır.
        $type = (string) ($_GET['type'] ?? '');
        if (!isset(Item::TYPES[$type])) {
            $d = Setting::get('default_tab', 'plugin');
            $type = isset(Item::TYPES[$d]) ? $d : 'plugin';
        }
        $catSlug = trim((string) ($_GET['category'] ?? ''));
        $q = trim((string) ($_GET['q'] ?? ''));
        $price = in_array($_GET['price'] ?? '', ['free', 'paid'], true) ? (string) $_GET['price'] : '';
        $sort = in_array($_GET['sort'] ?? '', ['popular', 'new', 'downloads', 'rating', 'free', 'paid'], true) ? (string) $_GET['sort'] : 'popular';
        $catId = $catSlug !== '' ? Category::query()->where('slug', $catSlug)->value('id') : null;
        $like = $q !== '' ? '%' . addcslashes($q, '%_\\') . '%' : null;

        // Tür dışındaki süzgeçler: hem liste hem sekme sayaçları aynı süzgeci kullanır.
        $filtered = function ($query) use ($catId, $like, $price) {
            if ($catId) {
                $query->where('category_id', $catId);
            }
            if ($like) {
                $query->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('summary', 'like', $like));
            }
            if ($price === 'free') {
                $query->where('price_cents', 0);
            } elseif ($price === 'paid') {
                $query->where('price_cents', '>', 0);
            }

            return $query;
        };

        $query = $filtered(Item::published()->with(['user:id,username,avatar_path', 'category:id,name,icon', 'latestVersion:id,item_id,version,created_at,compat_min,compat_max'])->where('type', $type));
        match ($sort) {
            'new' => $query->orderByDesc('published_at'),
            'downloads' => $query->orderByDesc('download_count')->orderByDesc('published_at'),
            'rating' => $query->orderByRaw('(rating_sum / GREATEST(review_count, 1)) DESC')->orderByDesc('review_count'),
            'free' => $query->orderBy('price_cents')->orderByDesc('download_count'),
            'paid' => $query->orderByDesc('price_cents')->orderByDesc('download_count'),
            default => $query->orderByDesc('is_featured')->orderByRaw('(download_count + reaction_count * 3) DESC')->orderByDesc('published_at'),
        };

        $perPage = max(4, min(48, Setting::int('per_page', 12)));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $total = (clone $query)->count();
        $items = $query->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $counts = $filtered(Item::published())->selectRaw('type, COUNT(*) c')->groupBy('type')->pluck('c', 'type')->all();
        $featured = ($page === 1 && $q === '' && $catSlug === '')
            ? Item::published()->where('type', $type)->where('is_featured', 1)->with(['user:id,username,avatar_path', 'category:id,name,icon'])->orderByDesc('published_at')->limit(6)->get()
            : collect();

        return $this->page('index', [
            'pageTitle' => lang('showcase.page_title') . ' - ' . lang('showcase.tab_' . $type),
            'items' => $items,
            'featured' => $featured,
            'counts' => $counts,
            'categories' => Category::query()->where('is_active', 1)->orderBy('sort_order')->orderBy('name')->get(),
            'filters' => ['type' => $type, 'category' => $catSlug, 'q' => $q, 'price' => $price, 'sort' => $sort],
            'qs' => http_build_query(array_filter(['type' => $type, 'category' => $catSlug, 'q' => $q, 'price' => $price, 'sort' => $sort === 'popular' ? '' : $sort], fn ($v) => $v !== '')),
            'pagination' => ['page' => $page, 'last' => max(1, (int) ceil($total / $perPage)), 'total' => $total],
            'widgets' => WidgetService::build(),
        ]);
    }

    // ---------- Detay ----------

    public function show(string $slug): string
    {
        $item = $this->visibleItem($slug);
        $me = $this->me();
        $item->load(['user:id,username,avatar_path,created_at', 'category:id,name,icon', 'screenshots']);
        $manage = $this->canManage($me, $item);

        if ($item->status === 'published' && !($me && (int) $me->id === (int) $item->user_id)) {
            DB::table('showcase_items')->where('id', $item->id)->increment('view_count');
        }

        $versions = $item->versions()->when(!$manage, fn ($q) => $q->where('status', 'published'))->get();
        $latest = $item->latest_version_id ? $versions->firstWhere('id', $item->latest_version_id) ?? $item->latestVersion : null;
        $latest ??= $manage ? $versions->first() : null;

        $reviews = Review::query()->with(['user:id,username,avatar_path', 'replies.user:id,username,avatar_path'])
            ->where('item_id', $item->id)->whereNull('parent_id')->whereNull('deleted_at')->where('status', 'visible')
            ->orderByDesc('id')->limit(100)->get();
        $dist = DB::table('showcase_reviews')->where('item_id', $item->id)->whereNull('parent_id')->whereNull('deleted_at')
            ->where('status', 'visible')->whereNotNull('rating')->selectRaw('rating, COUNT(*) c')->groupBy('rating')->pluck('c', 'rating')->all();
        $reactionCounts = DB::table('showcase_reactions')->where('item_id', $item->id)->selectRaw('type, COUNT(*) c')->groupBy('type')->pluck('c', 'type')->all();
        $myReaction = $me ? (string) DB::table('showcase_reactions')->where('item_id', $item->id)->where('user_id', $me->id)->value('type') : '';
        $hasReview = $me ? Review::query()->where('item_id', $item->id)->where('user_id', $me->id)->whereNull('parent_id')->whereNull('deleted_at')->exists() : false;

        $gate = ShowcaseGate::check($me, $item);
        $order = $me ? Order::query()->where('item_id', $item->id)->where('buyer_id', $me->id)->first() : null;

        return $this->page('show', [
            'pageTitle' => $item->title,
            'item' => $item,
            'versions' => $versions,
            'latest' => $latest,
            'reviews' => $reviews,
            'ratingDist' => $dist,
            'reactionCounts' => $reactionCounts,
            'myReaction' => $myReaction,
            'hasReview' => $hasReview,
            'gate' => $gate,
            'order' => $order,
            'manage' => $manage,
            'isOwner' => $me && (int) $me->id === (int) $item->user_id,
            'points' => $me ? (int) $me->reward_points : 0,
            'compatWarn' => $latest ? ShowcaseService::compatWarning($latest->compat_min, $latest->compat_max) : false,
            'authorCount' => Item::published()->where('user_id', $item->user_id)->count(),
            'descriptionHtml' => ShowcaseService::render((string) $item->description),
            'docsHtml' => ShowcaseService::render((string) $item->docs),
            'reactionTypes' => Reaction::TYPES,
            'minComment' => Setting::int('comment_min_len', 10),
            'canReport' => $me && !$manage,
            'widgets' => WidgetService::build((int) $item->id),
        ]);
    }

    public function userItems(string $username): string
    {
        $author = User::query()->where('username', $username)->first();
        if (!$author) {
            $this->notFound();
        }
        $items = Item::published()->with(['user:id,username,avatar_path', 'category:id,name,icon', 'latestVersion:id,item_id,version,created_at,compat_min,compat_max'])
            ->where('user_id', $author->id)->orderByDesc('published_at')->limit(60)->get();

        return $this->page('user', ['pageTitle' => lang('showcase.member_title', ['name' => $author->username]), 'author' => $author, 'items' => $items, 'widgets' => WidgetService::build()]);
    }

    // ---------- Gönderme / düzenleme ----------

    private function formData(?Item $item): array
    {
        return [
            'item' => $item,
            'categories' => Category::query()->where('is_active', 1)->orderBy('sort_order')->get(),
            'canSell' => ShowcaseService::can($this->me(), 'showcase.sell'),
            'maxFileMb' => Setting::int('max_file_mb', 25),
            'maxCoverMb' => Setting::int('max_cover_mb', 2),
            'maxShots' => Setting::int('max_shots', 8),
            'pointsOn' => Setting::get('points_enabled', '1') === '1',
            'manualOn' => Setting::get('manual_enabled', '1') === '1',
            'externalOn' => Setting::get('external_enabled', '1') === '1',
            'old' => $this->takeOld(),
        ];
    }

    /** Hatalı gönderimde formu doldurmak için tek kullanımlık eski girdi. */
    private function takeOld(): array
    {
        $s = $this->app->session();
        $old = $s->get('showcase_old', []);
        $s->remove('showcase_old');

        return is_array($old) ? $old : [];
    }

    public function create(): string
    {
        $u = $this->requireLogin();
        if (!ShowcaseService::can($u, 'showcase.submit')) {
            $this->fail(lang('showcase.err_no_submit'), core_url('vitrin'));
        }

        return $this->page('form', $this->formData(null) + ['pageTitle' => lang('showcase.share_title'), 'mode' => 'create']);
    }

    /**
     * Ortak alan doğrulaması. @return array{0:array,1:list<string>} [veri, hatalar]
     */
    private function collect(array $p, ?Item $existing): array
    {
        $err = [];
        $type = (string) ($p['type'] ?? '');
        if (!isset(Item::TYPES[$type])) {
            $err[] = lang('showcase.err_type');
        }
        $title = trim((string) ($p['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 80) {
            $err[] = lang('showcase.err_title');
        }
        $summary = trim((string) ($p['summary'] ?? ''));
        if ($summary === '' || mb_strlen($summary) > 160) {
            $err[] = lang('showcase.err_summary');
        }
        $catId = (int) ($p['category_id'] ?? 0);
        if ($catId > 0 && !Category::query()->where('id', $catId)->where('is_active', 1)->where(fn ($q) => $q->whereNull('type')->orWhere('type', $type))->exists()) {
            $err[] = lang('showcase.err_category');
        }
        $urls = [];
        foreach (['demo_url', 'support_url'] as $f) {
            $raw = trim((string) ($p[$f] ?? ''));
            $urls[$f] = $raw === '' ? null : (ShowcaseService::safeUrl($raw) ?: null);
            if ($raw !== '' && $urls[$f] === null) {
                $err[] = lang('showcase.err_url');
            }
        }
        $description = mb_substr(trim((string) ($p['description'] ?? '')), 0, 30000);
        $docs = mb_substr(trim((string) ($p['docs'] ?? '')), 0, 60000);

        // Fiyat ve indirme şartı.
        $currency = array_key_exists((string) ($p['currency'] ?? ''), Item::CURRENCIES) ? (string) $p['currency'] : 'POINTS';
        $priceRaw = str_replace(',', '.', trim((string) ($p['price'] ?? '0')));
        $priceNum = is_numeric($priceRaw) ? max(0.0, (float) $priceRaw) : 0.0;
        $cents = $currency === 'POINTS' ? (int) round($priceNum) : (int) round($priceNum * 100);
        $gate = in_array($p['gate'] ?? '', Item::GATES, true) ? (string) $p['gate'] : 'login';
        $mode = null;
        $external = null;
        $sellerNote = null;
        if ($cents > 0) {
            if (!ShowcaseService::can($this->me(), 'showcase.sell')) {
                $err[] = lang('showcase.err_no_sell');
            }
            $mode = (string) ($p['purchase_mode'] ?? 'points');
            $allowed = [
                'points' => $currency === 'POINTS' && Setting::get('points_enabled', '1') === '1',
                'manual' => Setting::get('manual_enabled', '1') === '1',
                'external' => Setting::get('external_enabled', '1') === '1',
            ];
            if (empty($allowed[$mode])) {
                $err[] = lang('showcase.err_mode');
                $mode = null;
            }
            // Satın alma bağlantısı (https) tüm ücretli modlarda verilebilir; yalnız "harici" modda zorunludur.
            $rawExt = trim((string) ($p['external_url'] ?? ''));
            if ($rawExt !== '') {
                $external = ShowcaseService::safeUrl($rawExt);
                if ($external === '' || !str_starts_with($external, 'https://')) {
                    $err[] = lang('showcase.err_external');
                    $external = null;
                }
            }
            if ($mode === 'external' && $external === null && $rawExt === '') {
                $err[] = lang('showcase.err_external');
            }
            if ($mode !== null) {
                $sellerNote = mb_substr(trim((string) ($p['seller_note'] ?? '')), 0, 500) ?: null;
            }
            $gate = 'purchase';
        } elseif ($gate === 'purchase') {
            $gate = 'login';
            $currency = 'POINTS';
        }

        $data = [
            'type' => $type, 'title' => $title, 'summary' => $summary, 'category_id' => $catId ?: null,
            'license' => mb_substr(trim((string) ($p['license'] ?? '')), 0, 40) ?: null,
            'demo_url' => $urls['demo_url'], 'support_url' => $urls['support_url'],
            'description' => $description, 'description_html' => ShowcaseService::render($description),
            'docs' => $docs, 'docs_html' => ShowcaseService::render($docs),
            'price_cents' => $cents, 'currency' => $currency, 'purchase_mode' => $mode, 'external_url' => $external,
            'seller_note' => $sellerNote, 'gate' => $gate,
        ];

        return [$data, $err];
    }

    /** Kapak + ekran görüntülerini kaydeder; hata mesajlarını döndürür. */
    private function handleImages(Item $item, array $files): array
    {
        $err = [];
        if (!empty($files['cover']['name'])) {
            $path = ShowcaseService::saveImage($files['cover'], Setting::int('max_cover_mb', 2), $e);
            if ($path) {
                $item->cover_path = $path;
                $item->save();
            } else {
                $err[] = lang('showcase.cover_label') . ': ' . $e;
            }
        }
        $shots = $files['screenshots'] ?? null;
        if ($shots && is_array($shots['name'] ?? null)) {
            $have = Screenshot::query()->where('item_id', $item->id)->count();
            $max = Setting::int('max_shots', 8);
            foreach ($shots['name'] as $i => $name) {
                if ($name === '' || $have >= $max) {
                    continue;
                }
                $f = ['name' => $name, 'tmp_name' => $shots['tmp_name'][$i], 'error' => $shots['error'][$i], 'size' => $shots['size'][$i]];
                $path = ShowcaseService::saveImage($f, Setting::int('max_cover_mb', 2), $e);
                if ($path) {
                    Screenshot::query()->create(['item_id' => $item->id, 'path' => $path, 'sort_order' => $have++]);
                } else {
                    $err[] = $name . ': ' . $e;
                }
            }
        }

        return $err;
    }

    public function store(): void
    {
        $u = $this->requireLogin();
        $this->checkCsrf(core_url('vitrin/yeni'));
        if (!ShowcaseService::can($u, 'showcase.submit')) {
            $this->fail(lang('showcase.err_no_submit'), core_url('vitrin'));
        }
        if (!ShowcaseService::throttle('submit.' . $u->id, Setting::int('submit_per_day', 5), 86400)) {
            $this->fail(lang('showcase.err_rate'), core_url('vitrin/panelim'));
        }
        [$data, $err] = $this->collect($_POST, null);
        if ($err) {
            $this->app->session()->set('showcase_old', $_POST);
            $this->fail(implode(' ', $err), core_url('vitrin/yeni'));
        }
        $data['user_id'] = $u->id;
        $data['slug'] = ShowcaseService::uniqueSlug($data['title']);
        $data['status'] = 'draft';
        $item = Item::query()->create($data);

        $errs = $this->handleImages($item, $_FILES);
        if (!empty($_FILES['package']['name']) || trim((string) ($_POST['download_url'] ?? '')) !== '') {
            if (!ShowcaseService::addVersion($item, $u, $_POST, $_FILES['package'] ?? [], $e)) {
                $errs[] = $e;
            }
        }
        if ($errs) {
            $this->flash('error', implode(' ', $errs));
        } else {
            $this->flash('success', lang('showcase.saved_draft'));
        }
        $this->redirect($this->itemUrl($item));
    }

    public function edit(string $slug): string
    {
        $item = $this->manageItem($slug);
        $item->load(['screenshots', 'versions']);

        return $this->page('form', $this->formData($item) + ['pageTitle' => lang('showcase.edit_title'), 'mode' => 'edit']);
    }

    public function update(string $slug): void
    {
        $u = $this->requireLogin();
        $item = $this->manageItem($slug);
        $this->checkCsrf($this->itemUrl($item, '/duzenle'));
        [$data, $err] = $this->collect($_POST, $item);
        if ($err) {
            $this->fail(implode(' ', $err), $this->itemUrl($item, '/duzenle'));
        }
        // Ücretli satılmış öğenin fiyat/mod bilgisi, bekleyen/ödenmiş sipariş varken değişmez (mevcut alıcıyı etkilemesin: fiyat siparişe kopyalanır).
        $item->fill($data);
        if ($item->status === 'rejected') {
            $item->status = 'draft';
        }
        $item->save();
        $errs = $this->handleImages($item, $_FILES);
        $this->flash($errs ? 'error' : 'success', $errs ? implode(' ', $errs) : lang('showcase.saved'));
        $this->redirect($this->itemUrl($item));
    }

    public function submit(string $slug): void
    {
        $u = $this->requireLogin();
        $item = $this->manageItem($slug);
        $this->checkCsrf($this->itemUrl($item));
        if (!in_array($item->status, ['draft', 'rejected'], true)) {
            $this->redirect($this->itemUrl($item));
        }
        $missing = ShowcaseService::missingForSubmit($item);
        if ($missing) {
            $this->fail(lang('showcase.err_missing') . ' ' . implode(', ', array_map('lang', $missing)), $this->itemUrl($item, '/duzenle'));
        }
        if ($item->isPaid() && !ShowcaseService::can($u, 'showcase.sell')) {
            $this->fail(lang('showcase.err_no_sell'), $this->itemUrl($item, '/duzenle'));
        }
        if (ShowcaseService::isStaff($u) || Setting::get('require_approval', '1') !== '1') {
            ShowcaseService::publishItem($item, $u);
            $this->flash('success', lang('showcase.published'));
        } else {
            $item->forceFill(['status' => 'pending', 'reject_reason' => null])->save();
            $this->flash('success', lang('showcase.submitted'));
        }
        $this->redirect($this->itemUrl($item));
    }

    public function archive(string $slug): void
    {
        $this->requireLogin();
        $item = $this->manageItem($slug);
        $this->checkCsrf($this->itemUrl($item));
        if (($_POST['action'] ?? '') === 'delete' && !Order::query()->where('item_id', $item->id)->where('status', 'paid')->exists()) {
            $item->forceFill(['deleted_at' => now()])->save();
            $this->flash('success', lang('showcase.deleted'));
            $this->redirect(core_url('vitrin/panelim'));
        }
        $item->forceFill(['status' => 'archived'])->save();
        $this->flash('success', lang('showcase.archived'));
        $this->redirect(core_url('vitrin/panelim'));
    }

    // ---------- Üye paneli ----------

    public function panel(): string
    {
        $u = $this->requireLogin();
        $items = Item::query()->where('user_id', $u->id)->whereNull('deleted_at')->orderByDesc('id')->get();
        $pendingOrders = Order::query()->with(['item:id,title,slug', 'buyer:id,username'])->where('seller_id', $u->id)->where('status', 'pending')->orderBy('id')->get();
        $purchases = Order::query()->with(['item:id,title,slug,latest_version_id'])->where('buyer_id', $u->id)->whereIn('status', ['paid', 'pending'])->orderByDesc('id')->limit(50)->get();
        $sales = DB::table('showcase_orders')->where('seller_id', $u->id)->where('status', 'paid')->selectRaw('COUNT(*) c, COALESCE(SUM(seller_earn_cents),0) s')->first();

        return $this->page('panel', [
            'pageTitle' => lang('showcase.panel_title'),
            'items' => $items,
            'pendingOrders' => $pendingOrders,
            'purchases' => $purchases,
            'stats' => [
                'items' => $items->count(),
                'downloads' => (int) $items->sum('download_count'),
                'sales' => (int) ($sales->c ?? 0),
                'earned' => (int) ($sales->s ?? 0),
            ],
        ]);
    }
}
