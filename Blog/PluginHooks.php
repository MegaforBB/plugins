<?php

declare(strict_types=1);

namespace Plugins\Blog;

use Plugins\Blog\Models\Post;
use Plugins\Blog\Models\Setting;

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
                'icon' => 'ti-pencil',
                'label' => lang('blog.admin_title'),
                'url' => core_url($adminPath . '/blog'),
                'match' => '/' . $adminPath . '/blog',
            ];
        }
        unset($group);

        return $navGroups;
    }

    private static function moduleOn(): bool
    {
        try {
            $cache = app()?->cache();
            $on = $cache?->get('blog.enabled');
            if ($on === null) {
                $on = Setting::enabled();
                $cache?->set('blog.enabled', $on, 60);
            }

            return (bool) $on;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Blog sayfalarında çekirdeğin taban SEO değerleri (BaseController bunları her zaman ayardan yazar) yerine
     * denetleyicinin verdiği 'blog_seo' kullanılır. SeoPro (öncelik 20) bunun ardından çalışır ve bu değerleri taban alır.
     */
    public static function viewData(array $data, string $contentView = ''): array
    {
        if (!str_starts_with($contentView, '@Blog/') || empty($data['blog_seo']) || !is_array($data['blog_seo'])) {
            return $data;
        }
        foreach ($data['blog_seo'] as $k => $v) {
            if ($v !== null && $v !== '') {
                $data[$k] = $v;
            }
        }

        return $data;
    }

    /** Site araması kaynağı: yalnız yayındaki yazılar. */
    public static function searchSources(array $sources): array
    {
        if (!self::moduleOn()) {
            return $sources;
        }
        $sources['blog'] = [
            'icon' => 'fa-pen-nib',
            'label' => lang('blog.nav_label'),
            'search' => static function (string $query, int $limit, int $offset): array {
                $like = '%' . addcslashes($query, '%_\\') . '%';
                $base = Post::live()->with('user:id,username')->where(function ($q) use ($like) {
                    $q->where('title', 'like', $like)->orWhere('excerpt', 'like', $like)->orWhere('body', 'like', $like);
                });
                $total = (clone $base)->count();
                $items = (clone $base)->orderByDesc('published_at')->offset($offset)->limit($limit)->get()
                    ->map(fn (Post $p) => [
                        'id' => (int) $p->id,
                        'title' => $p->title,
                        'slug' => $p->slug,
                        'username' => $p->user->username ?? '',
                        'category_name' => lang('blog.nav_label'),
                        'status' => '',
                        'vote_count' => (int) $p->like_count,
                        'views_count' => (int) $p->view_count,
                        'snippet' => mb_substr((string) $p->excerpt, 0, 200),
                        'created_at' => $p->published_at?->format('Y-m-d') ?? '',
                        'url' => core_url('blog/' . rawurlencode((string) $p->slug)),
                    ])->all();

                return ['items' => $items, 'total' => $total];
            },
        ];

        return $sources;
    }

    /** Üye profili: yalnız yayındaki yazılar (taslak/onaydakiler başkasına sızmaz). */
    public static function profileExtras(array $extras): array
    {
        if (!self::moduleOn()) {
            return $extras;
        }
        $url = static fn ($p) => core_url('blog/' . ($p->slug ?? $p->id));
        $extras['blog'] = [
            'label' => lang('blog.nav_label'),
            'icon' => 'fa-pen-nib',
            'count' => static fn (int $userId): int => (int) Post::live()->where('user_id', $userId)->count(),
            'monthly' => static fn (int $userId, $since) => Post::live()->where('user_id', $userId)
                ->where('published_at', '>=', $since)
                ->selectRaw("DATE_FORMAT(published_at, '%Y-%m') as ym, COUNT(*) as cnt")->groupBy('ym')->get(),
            'stream' => static function (int $userId, int $limit) use ($url): array {
                $out = [];
                foreach (Post::live()->where('user_id', $userId)->orderByDesc('published_at')->limit($limit)->get(['id', 'title', 'slug', 'excerpt', 'published_at']) as $p) {
                    $out[] = (object) [
                        'kind' => 'blog',
                        'icon' => 'fa-pen-nib',
                        'activity_label' => lang('blog.activity_wrote'),
                        'title' => $p->title,
                        'url' => $url($p),
                        'context' => lang('blog.nav_label'),
                        'excerpt' => $p->excerpt,
                        'created_at' => $p->published_at?->format('d.m.Y H:i'),
                        'sort_at' => $p->published_at?->format('Y-m-d H:i:s') ?? '',
                        'type_label' => lang('blog.nav_label'),
                    ];
                }

                return $out;
            },
            'list' => static fn (int $userId): array => Post::live()->where('user_id', $userId)
                ->orderByDesc('published_at')->limit(50)->get(['id', 'title', 'slug', 'view_count', 'published_at'])
                ->map(fn ($p) => (object) [
                    'id' => $p->id,
                    'title' => $p->title,
                    'slug' => $p->slug,
                    'vote_count' => $p->view_count,
                    'status' => lang('blog.nav_label'),
                    'created_at' => $p->published_at?->format('Y-m-d H:i:s'),
                    'url' => $url($p),
                ])->all(),
            'list_view' => '@Blog/frontend/member-posts',
            'list_title' => static fn (string $name): string => lang('blog.member_title', ['name' => $name]),
        ];

        return $extras;
    }
}
