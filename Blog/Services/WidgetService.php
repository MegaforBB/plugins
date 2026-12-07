<?php

declare(strict_types=1);

namespace Plugins\Blog\Services;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Blog\Models\Post;
use Plugins\Blog\Models\Setting;

/**
 * Yan sütun widget'ları: ayarlardan açılıp kapatılır, sıralanır, madde sayısı verilir (w_<ad>_on / _n / _o).
 * DEFS: ad => [varsayılan açık, varsayılan madde, varsayılan sıra]
 */
final class WidgetService
{
    public const DEFS = [
        'search' => [1, 0, 10],
        'popular' => [1, 5, 20],
        'latest' => [1, 5, 30],
        'categories' => [1, 0, 40],
        'tags' => [1, 20, 50],
        'archive' => [1, 6, 60],
        'featured' => [0, 3, 70],
    ];

    /** @return array<string, array{on:bool,n:int,order:int}> */
    public static function config(): array
    {
        $out = [];
        foreach (self::DEFS as $k => [$on, $n, $o]) {
            $out[$k] = [
                'on' => Setting::get('w_' . $k . '_on', (string) $on) === '1',
                'n' => max(0, min(30, Setting::int('w_' . $k . '_n', $n))),
                'order' => Setting::int('w_' . $k . '_o', $o),
            ];
        }

        return $out;
    }

    /** @return list<array<string,mixed>> sıralı, açık widget'lar (şablon: partials/widgets) */
    public static function build(): array
    {
        $cfg = self::config();
        uasort($cfg, static fn ($a, $b) => $a['order'] <=> $b['order']);
        $out = [];
        foreach ($cfg as $key => $c) {
            if (!$c['on']) {
                continue;
            }
            $w = ['key' => $key];
            $n = $c['n'];
            switch ($key) {
                case 'search':
                    break;
                case 'popular':
                    $w['items'] = Post::live()->orderByDesc('view_count')->limit($n)->get(['id', 'slug', 'title', 'view_count']);
                    break;
                case 'latest':
                    $w['items'] = Post::live()->orderByDesc('published_at')->limit($n)->get(['id', 'slug', 'title', 'published_at']);
                    break;
                case 'featured':
                    $w['items'] = Post::live()->where('is_featured', 1)->orderByDesc('published_at')->limit($n)->get(['id', 'slug', 'title', 'published_at']);
                    break;
                case 'categories':
                    $w['cats'] = DB::table('blog_categories')->where('is_active', 1)->where('post_count', '>', 0)->orderBy('sort_order')->orderBy('name')->get(['slug', 'name', 'post_count', 'color']);
                    break;
                case 'tags':
                    $w['tags'] = DB::table('blog_tags')->where('post_count', '>', 0)->orderByDesc('post_count')->orderBy('name')->limit($n)->get(['slug', 'name', 'post_count']);
                    break;
                case 'archive':
                    $w['months'] = Post::live()->selectRaw("DATE_FORMAT(published_at, '%Y-%m') ym, COUNT(*) c")->groupBy('ym')->orderByDesc('ym')->limit($n)->get();
                    break;
            }
            if (isset($w['items']) && $w['items']->isEmpty()) {
                continue;
            }
            if ((isset($w['cats']) && $w['cats']->isEmpty()) || (isset($w['tags']) && $w['tags']->isEmpty()) || (isset($w['months']) && $w['months']->isEmpty())) {
                continue;
            }
            $out[] = $w;
        }

        return $out;
    }
}
