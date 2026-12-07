<?php

declare(strict_types=1);

namespace Plugins\Showcase;

use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Setting;

final class PluginHooks
{
    /** @param array<string, string|int|float> $lines */
    public static function translatorLines(array $lines, string $locale): array
    {
        $file = __DIR__ . '/lang/' . ($locale === 'en' ? 'en' : 'tr') . '.php';
        $extra = is_file($file) ? require $file : [];

        return array_merge($lines, is_array($extra) ? $extra : []);
    }

    public static function adminMenu(array $navGroups): array
    {
        $adminPath = (string) env('ADMIN_PATH', 'admin');
        foreach ($navGroups as &$group) {
            if (($group['id'] ?? '') !== 'addons') {
                continue;
            }
            $group['children'][] = [
                'icon' => 'ti-building-store',
                'label' => lang('showcase.admin_title'),
                'url' => core_url($adminPath . '/vitrin'),
                'match' => '/' . $adminPath . '/vitrin',
            ];
        }
        unset($group);

        return $navGroups;
    }

    private static function moduleOn(): bool
    {
        try {
            $cache = app()?->cache();
            $on = $cache?->get('showcase.enabled');
            if ($on === null) {
                $on = Setting::enabled();
                $cache?->set('showcase.enabled', $on, 60);
            }

            return (bool) $on;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Site araması kaynağı: yalnız yayındaki öğeler. */
    public static function searchSources(array $sources): array
    {
        if (!self::moduleOn()) {
            return $sources;
        }
        $sources['showcase'] = [
            'icon' => 'fa-store',
            'label' => lang('showcase.nav_label'),
            'search' => static function (string $query, int $limit, int $offset): array {
                $like = '%' . addcslashes($query, '%_\\') . '%';
                $base = Item::published()->with('user:id,username')->where(function ($q) use ($like) {
                    $q->where('title', 'like', $like)->orWhere('summary', 'like', $like);
                });
                $total = (clone $base)->count();
                $items = (clone $base)->orderByDesc('download_count')->offset($offset)->limit($limit)->get()
                    ->map(fn (Item $i) => [
                        'id' => (int) $i->id,
                        'title' => $i->title,
                        'slug' => $i->slug,
                        'username' => $i->user->username ?? '',
                        'category_name' => lang('showcase.type_' . $i->type),
                        'status' => '',
                        'vote_count' => (int) $i->reaction_count,
                        'views_count' => (int) $i->view_count,
                        'snippet' => mb_substr(strip_tags((string) $i->summary), 0, 200),
                        'created_at' => $i->published_at?->format('Y-m-d') ?? '',
                        'url' => core_url('vitrin/' . rawurlencode((string) $i->slug)),
                    ])->all();

                return ['items' => $items, 'total' => $total];
            },
        ];

        return $sources;
    }

    /** Üye profili: yalnız yayındaki kaynaklar (taslak/incelemedekiler başkasına sızmaz). */
    public static function profileExtras(array $extras): array
    {
        if (!self::moduleOn()) {
            return $extras;
        }
        $url = static fn ($i) => core_url('vitrin/' . ($i->slug ?? $i->id));
        $extras['showcase'] = [
            'label' => lang('showcase.nav_label'),
            'icon' => 'fa-store',
            'count' => static fn (int $userId): int => (int) Item::published()->where('user_id', $userId)->count(),
            'monthly' => static fn (int $userId, $since) => Item::published()->where('user_id', $userId)
                ->where('published_at', '>=', $since)
                ->selectRaw("DATE_FORMAT(published_at, '%Y-%m') as ym, COUNT(*) as cnt")->groupBy('ym')->get(),
            'stream' => static function (int $userId, int $limit) use ($url): array {
                $out = [];
                foreach (Item::published()->where('user_id', $userId)->orderByDesc('published_at')->limit($limit)->get(['id', 'title', 'slug', 'published_at']) as $i) {
                    $out[] = (object) [
                        'kind' => 'showcase',
                        'icon' => 'fa-store',
                        'activity_label' => lang('showcase.activity_shared'),
                        'title' => $i->title,
                        'url' => $url($i),
                        'context' => lang('showcase.nav_label'),
                        'excerpt' => null,
                        'created_at' => $i->published_at?->format('d.m.Y H:i'),
                        'sort_at' => $i->published_at?->format('Y-m-d H:i:s') ?? '',
                        'type_label' => lang('showcase.nav_label'),
                    ];
                }

                return $out;
            },
            'list' => static fn (int $userId): array => Item::published()->where('user_id', $userId)
                ->orderByDesc('published_at')->limit(50)->get(['id', 'title', 'slug', 'type', 'download_count', 'published_at'])
                ->map(fn ($i) => (object) [
                    'id' => $i->id,
                    'title' => $i->title,
                    'slug' => $i->slug,
                    'vote_count' => $i->download_count,
                    'status' => lang('showcase.type_' . $i->type),
                    'created_at' => $i->published_at?->format('Y-m-d H:i:s'),
                    'url' => $url($i),
                ])->all(),
            'list_view' => '@Showcase/frontend/member-items',
            'list_title' => static fn (string $name): string => lang('showcase.member_title', ['name' => $name]),
        ];

        return $extras;
    }
}
