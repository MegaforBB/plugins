<?php

declare(strict_types=1);

namespace Plugins\Showcase\Services;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Setting;

/**
 * Vitrin yan widget'ları: en çok indirilen temalar/eklentiler, en yeni, rastgele, en yüksek puanlı, öne çıkanlar, kategoriler, istatistik.
 * Açık/kapalı, madde sayısı ve sıra Yönetim → Vitrin → Ayarlar'dan (showcase_settings: w_<ad>_on / _n / _o).
 */
final class WidgetService
{
    /** ad => [varsayılan açık, madde sayısı, sıra, ikon] */
    public const DEFS = [
        'top_themes' => [1, 5, 10, 'fa-palette'],
        'top_plugins' => [1, 5, 20, 'fa-puzzle-piece'],
        'newest' => [1, 5, 30, 'fa-clock'],
        'random' => [0, 3, 40, 'fa-shuffle'],
        'top_rated' => [0, 5, 50, 'fa-star'],
        'featured' => [0, 4, 60, 'fa-award'],
        'categories' => [1, 0, 70, 'fa-folder-tree'],
        'stats' => [0, 0, 80, 'fa-chart-simple'],
    ];

    /** @return array<string, array{on:bool,n:int,order:int}> */
    public static function config(): array
    {
        $out = [];
        foreach (self::DEFS as $k => [$on, $n, $o]) {
            $out[$k] = [
                'on' => Setting::get('w_' . $k . '_on', (string) $on) === '1',
                'n' => max(0, min(20, Setting::int('w_' . $k . '_n', $n))),
                'order' => Setting::int('w_' . $k . '_o', $o),
            ];
        }

        return $out;
    }

    private static function base(?int $exclude)
    {
        return Item::published()->select(['id', 'slug', 'title', 'type', 'cover_path', 'download_count', 'review_count', 'rating_sum', 'price_cents', 'currency'])
            ->when($exclude, fn ($q) => $q->where('id', '!=', $exclude));
    }

    /**
     * Açık widget'ları sıraya göre, verileriyle döndürür. Boş sonuçlu widget gösterilmez.
     *
     * @return list<array{key:string,icon:string,items?:iterable,cats?:array,stats?:array}>
     */
    public static function build(?int $exclude = null): array
    {
        $cfg = self::config();
        uasort($cfg, fn ($a, $b) => $a['order'] <=> $b['order']);
        $out = [];
        foreach ($cfg as $k => $c) {
            if (!$c['on']) {
                continue;
            }
            $w = ['key' => $k, 'icon' => self::DEFS[$k][3]];
            $n = max(1, $c['n'] ?: self::DEFS[$k][1]);
            switch ($k) {
                case 'top_themes':
                case 'top_plugins':
                    $w['items'] = self::base($exclude)->where('type', $k === 'top_themes' ? 'theme' : 'plugin')->orderByDesc('download_count')->orderByDesc('id')->limit($n)->get();
                    break;
                case 'newest':
                    $w['items'] = self::base($exclude)->orderByDesc('published_at')->orderByDesc('id')->limit($n)->get();
                    break;
                case 'random':
                    $total = (int) self::base($exclude)->count();
                    $q = self::base($exclude);
                    $w['items'] = $total > 2000
                        ? $q->orderBy('id')->offset(random_int(0, max(0, $total - $n)))->limit($n)->get()
                        : $q->inRandomOrder()->limit($n)->get();
                    break;
                case 'top_rated':
                    $w['items'] = self::base($exclude)->where('review_count', '>', 0)->orderByRaw('(rating_sum / review_count) DESC')->orderByDesc('review_count')->limit($n)->get();
                    break;
                case 'featured':
                    $w['items'] = self::base($exclude)->where('is_featured', 1)->orderByDesc('published_at')->limit($n)->get();
                    break;
                case 'categories':
                    $w['cats'] = DB::table('showcase_categories as c')
                        ->join('showcase_items as i', 'i.category_id', '=', 'c.id')
                        ->where('c.is_active', 1)->where('i.status', 'published')->whereNull('i.deleted_at')
                        ->groupBy('c.id', 'c.slug', 'c.name', 'c.type', 'c.sort_order')->orderBy('c.sort_order')->orderBy('c.name')
                        ->get(['c.slug', 'c.name', 'c.type', DB::raw('COUNT(i.id) AS cnt')])->all();
                    break;
                case 'stats':
                    $t = Item::published()->selectRaw('type, COUNT(*) c, COALESCE(SUM(download_count),0) d')->groupBy('type')->get()->keyBy('type');
                    $w['stats'] = [
                        'items' => (int) $t->sum('c'), 'downloads' => (int) $t->sum('d'),
                        'themes' => (int) ($t['theme']->c ?? 0), 'plugins' => (int) ($t['plugin']->c ?? 0), 'cores' => (int) ($t['core']->c ?? 0),
                    ];
                    break;
            }
            $empty = (isset($w['items']) && count($w['items']) === 0) || (isset($w['cats']) && $w['cats'] === []);
            if (!$empty) {
                $out[] = $w;
            }
        }

        return $out;
    }
}
