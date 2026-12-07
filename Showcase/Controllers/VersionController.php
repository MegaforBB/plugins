<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers;

use Plugins\Showcase\Models\Screenshot;
use Plugins\Showcase\Models\Setting;
use Plugins\Showcase\Models\Version;
use Plugins\Showcase\Services\ShowcaseService;

/** Sürüm (dosya) ve ekran görüntüsü yönetimi. */
class VersionController extends BaseShowcaseController
{
    public function form(string $slug): string
    {
        $item = $this->manageItem($slug);

        return $this->page('version-form', [
            'pageTitle' => lang('showcase.add_version'),
            'item' => $item,
            'maxFileMb' => Setting::int('max_file_mb', 25),
        ]);
    }

    public function store(string $slug): void
    {
        $u = $this->requireLogin();
        $item = $this->manageItem($slug);
        $back = $this->itemUrl($item, '/surum');
        $this->checkCsrf($back);
        $v = ShowcaseService::addVersion($item, $u, $_POST, $_FILES['package'] ?? [], $err);
        if (!$v) {
            $this->fail((string) $err, $back);
        }
        $this->flash('success', $v->status === 'published' ? lang('showcase.version_published') : lang('showcase.version_pending'));
        $this->redirect($this->itemUrl($item));
    }

    public function destroy(string $slug, string $versionId): void
    {
        $this->requireLogin();
        $item = $this->manageItem($slug);
        $this->checkCsrf($this->itemUrl($item));
        $v = Version::query()->where('id', (int) $versionId)->where('item_id', $item->id)->first();
        if ($v) {
            $total = Version::query()->where('item_id', $item->id)->count();
            if ($item->status === 'published' && $total <= 1) {
                $this->fail(lang('showcase.err_last_version'), $this->itemUrl($item));
            }
            @unlink(ShowcaseService::filesDir() . '/' . basename((string) $v->file_stored));
            $v->delete();
            ShowcaseService::refreshLatestVersion((int) $item->id);
        }
        $this->flash('success', lang('showcase.version_deleted'));
        $this->redirect($this->itemUrl($item));
    }

    public function shotStore(string $slug): void
    {
        $this->requireLogin();
        $item = $this->manageItem($slug);
        $this->checkCsrf($this->itemUrl($item, '/duzenle'));
        $f = $_FILES['screenshot'] ?? null;
        $have = Screenshot::query()->where('item_id', $item->id)->count();
        if ($have >= Setting::int('max_shots', 8)) {
            $this->fail(lang('showcase.err_max_shots'), $this->itemUrl($item, '/duzenle'));
        }
        $path = $f ? ShowcaseService::saveImage($f, Setting::int('max_cover_mb', 2), $err) : null;
        if (!$path) {
            $this->fail((string) ($err ?? lang('showcase.err_upload')), $this->itemUrl($item, '/duzenle'));
        }
        Screenshot::query()->create(['item_id' => $item->id, 'path' => $path, 'sort_order' => $have]);
        $this->redirect($this->itemUrl($item, '/duzenle'));
    }

    public function shotDestroy(string $slug, string $shotId): void
    {
        $this->requireLogin();
        $item = $this->manageItem($slug);
        $this->checkCsrf($this->itemUrl($item, '/duzenle'));
        Screenshot::query()->where('id', (int) $shotId)->where('item_id', $item->id)->delete();
        $this->redirect($this->itemUrl($item, '/duzenle'));
    }
}
