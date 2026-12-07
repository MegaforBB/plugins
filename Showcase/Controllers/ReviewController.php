<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Reaction;
use Plugins\Showcase\Models\Review;
use Plugins\Showcase\Models\Setting;
use Plugins\Showcase\Services\ShowcaseService;

/** Tepki, yorum + puan, yazar yanıtı, rapor. */
class ReviewController extends BaseShowcaseController
{
    private function publishedItem(string $slug): Item
    {
        $item = Item::published()->where('slug', $slug)->first();
        if (!$item) {
            $this->notFound();
        }

        return $item;
    }

    public function react(string $slug): void
    {
        $u = $this->requireLogin();
        $item = $this->publishedItem($slug);
        $back = $this->itemUrl($item);
        $this->checkCsrf($back);
        if (!ShowcaseService::can($u, 'showcase.review') || (int) $u->id === (int) $item->user_id) {
            $this->fail(lang('showcase.err_no_react'), $back);
        }
        $type = (string) ($_POST['type'] ?? '');
        if (!isset(Reaction::TYPES[$type])) {
            $this->redirect($back);
        }
        $row = Reaction::query()->where('item_id', $item->id)->where('user_id', $u->id)->first();
        $new = false;
        if ($row && $row->type === $type) {
            $row->delete(); // aynı tepkiye tekrar tıklama = geri al
        } elseif ($row) {
            $row->type = $type;
            $row->save();
        } else {
            Reaction::query()->create(['item_id' => $item->id, 'user_id' => $u->id, 'type' => $type]);
            $new = true;
        }
        ShowcaseService::refreshCounters((int) $item->id);
        if ($new) {
            ShowcaseService::notify((int) $item->user_id, 'showcase_reaction', $item, $u, ['message' => lang('showcase.n_reaction', ['user' => $u->username, 'title' => $item->title])]);
        }
        $this->jsonOrBack(['ok' => true, 'count' => (int) DB::table('showcase_items')->where('id', $item->id)->value('reaction_count')], $back);
    }

    /** Yeni yorum (puanlı); kullanıcının zaten puanlı yorumu varsa onu günceller. */
    public function store(string $slug): void
    {
        $u = $this->requireLogin();
        $item = $this->publishedItem($slug);
        $back = $this->itemUrl($item) . '#yorumlar';
        $this->checkCsrf($back);
        if (!ShowcaseService::can($u, 'showcase.review') || (int) $u->id === (int) $item->user_id) {
            $this->fail(lang('showcase.err_no_review'), $back);
        }
        $rating = (int) ($_POST['rating'] ?? 0);
        $body = trim((string) ($_POST['body'] ?? ''));
        $min = max(1, Setting::int('comment_min_len', 10));
        if ($rating < 1 || $rating > 5) {
            $this->fail(lang('showcase.err_rating'), $back);
        }
        if (mb_strlen($body) < $min || mb_strlen($body) > 5000) {
            $this->fail(lang('showcase.err_comment_len', ['min' => $min]), $back);
        }
        if (!ShowcaseService::throttle('review.' . $u->id, Setting::int('review_per_hour', 10), 3600)) {
            $this->fail(lang('showcase.err_rate'), $back);
        }
        $row = Review::query()->where('item_id', $item->id)->where('user_id', $u->id)->whereNull('parent_id')->whereNull('deleted_at')->first();
        if ($row) {
            $row->fill(['rating' => $rating, 'body' => $body, 'edited_at' => now()])->save();
        } else {
            Review::query()->create(['item_id' => $item->id, 'user_id' => $u->id, 'rating' => $rating, 'body' => $body, 'status' => 'visible']);
            ShowcaseService::notify((int) $item->user_id, 'showcase_review', $item, $u, ['message' => lang('showcase.n_review', ['user' => $u->username, 'title' => $item->title])]);
        }
        ShowcaseService::refreshCounters((int) $item->id);
        $this->flash('success', lang('showcase.review_saved'));
        $this->redirect($back);
    }

    /** Yazar (veya personel) yanıtı: tek seviye, puansız. */
    public function reply(string $id): void
    {
        $u = $this->requireLogin();
        $parent = Review::query()->whereNull('parent_id')->whereNull('deleted_at')->find((int) $id);
        $item = $parent ? Item::published()->find($parent->item_id) : null;
        if (!$item) {
            $this->notFound();
        }
        $back = $this->itemUrl($item) . '#yorumlar';
        $this->checkCsrf($back);
        if (!$this->canManage($u, $item)) {
            $this->fail(lang('showcase.err_no_review'), $back);
        }
        $body = trim((string) ($_POST['body'] ?? ''));
        if ($body === '' || mb_strlen($body) > 3000) {
            $this->fail(lang('showcase.err_comment_len', ['min' => 1]), $back);
        }
        Review::query()->create(['item_id' => $item->id, 'user_id' => $u->id, 'parent_id' => $parent->id, 'body' => $body, 'status' => 'visible']);
        ShowcaseService::notify((int) $parent->user_id, 'showcase_reply', $item, $u, ['message' => lang('showcase.n_reply', ['user' => $u->username, 'title' => $item->title])]);
        $this->redirect($back);
    }

    public function destroy(string $id): void
    {
        $u = $this->requireLogin();
        $r = Review::query()->whereNull('deleted_at')->find((int) $id);
        $item = $r ? Item::query()->find($r->item_id) : null;
        if (!$r || !$item) {
            $this->notFound();
        }
        $back = $this->itemUrl($item) . '#yorumlar';
        $this->checkCsrf($back);
        if ((int) $r->user_id !== (int) $u->id && !ShowcaseService::isStaff($u)) {
            $this->fail(lang('showcase.err_no_review'), $back);
        }
        $r->forceFill(['deleted_at' => now()])->save();
        ShowcaseService::refreshCounters((int) $item->id);
        $this->redirect($back);
    }

    public function report(string $slug): void
    {
        $u = $this->requireLogin();
        $item = $this->publishedItem($slug);
        $back = $this->itemUrl($item);
        $this->checkCsrf($back);
        $reason = in_array($_POST['reason'] ?? '', ['spam', 'malware', 'broken', 'copyright', 'other'], true) ? (string) $_POST['reason'] : 'other';
        DB::table('showcase_reports')->insertOrIgnore([
            'item_id' => $item->id, 'reporter_id' => $u->id, 'reason' => $reason,
            'note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 500) ?: null, 'status' => 'pending', 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $this->flash('success', lang('showcase.report_sent'));
        $this->redirect($back);
    }
}
