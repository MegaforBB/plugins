<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers;

use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Order;
use Plugins\Showcase\Services\OrderService;
use Plugins\Showcase\Services\ShowcaseService;

/** Satın alma ve manuel/harici sipariş onayı. */
class OrderController extends BaseShowcaseController
{
    public function buy(string $slug): void
    {
        $u = $this->requireLogin();
        $item = Item::published()->where('slug', $slug)->first();
        if (!$item) {
            $this->notFound();
        }
        $back = $this->itemUrl($item);
        $this->checkCsrf($back);
        if (!ShowcaseService::can($u, 'showcase.download')) {
            $this->fail(lang('showcase.gate_denied'), $back);
        }

        if ($item->purchase_mode === 'points') {
            $r = OrderService::buyWithPoints($u, $item);
            if (!$r['ok']) {
                $this->fail(lang('showcase.buy_err_' . ($r['error'] ?? 'db')), $back);
            }
            if (($r['error'] ?? '') !== 'owned') {
                ShowcaseService::notify((int) $item->user_id, 'showcase_sale', $item, $u, ['message' => lang('showcase.n_sale', ['user' => $u->username, 'title' => $item->title])]);
            }
            $this->flash('success', lang('showcase.buy_ok'));
        } else {
            $r = OrderService::requestOrder($u, $item, (string) ($_POST['note'] ?? ''));
            if (!$r['ok']) {
                $this->fail(lang('showcase.buy_err_' . ($r['error'] ?? 'db')), $back);
            }
            ShowcaseService::notify((int) $item->user_id, 'showcase_sale', $item, $u, ['message' => lang('showcase.n_order_pending', ['user' => $u->username, 'title' => $item->title])]);
            $this->flash('success', lang('showcase.order_requested'));
        }
        $this->redirect($back . '#indir');
    }

    /** Satıcı (veya vitrin yöneticisi) bekleyen siparişi onaylar/reddeder. */
    public function decide(string $id): void
    {
        $u = $this->requireLogin();
        $order = Order::query()->with('item')->find((int) $id);
        if (!$order || !$order->item) {
            $this->notFound();
        }
        $back = core_url('vitrin/panelim');
        $this->checkCsrf($back);
        if ((int) $order->seller_id !== (int) $u->id && !ShowcaseService::can($u, 'showcase.manage')) {
            $this->fail(lang('showcase.err_no_review'), $back);
        }
        $approve = ($_POST['decision'] ?? '') === 'approve';
        if (OrderService::decide($order, $u, $approve)) {
            ShowcaseService::notify((int) $order->buyer_id, $approve ? 'showcase_order_confirmed' : 'showcase_order_rejected', $order->item, $u, [
                'message' => lang($approve ? 'showcase.n_order_ok' : 'showcase.n_order_no', ['title' => $order->item->title]),
            ]);
            $this->flash('success', lang('showcase.order_decided'));
        }
        $this->redirect($back);
    }
}
