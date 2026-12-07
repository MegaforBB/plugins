<?php

declare(strict_types=1);

namespace Plugins\Idelist;

use Plugins\Idelist\Models\Idea;
use Plugins\Idelist\Models\IdelistSetting;

final class PluginHooks
{
    /**
     * Eklentinin dil satırlarını (lang/tr.php, lang/en.php) çekirdek çevirilerine ekler.
     *
     * @param array<string, string|int|float> $lines
     * @return array<string, string|int|float>
     */
    public static function translatorLines(array $lines, string $locale): array
    {
        $file = __DIR__ . '/lang/' . ($locale === 'en' ? 'en' : 'tr') . '.php';
        $extra = is_file($file) ? require $file : [];

        return array_merge($lines, is_array($extra) ? $extra : []);
    }

    /**
     * @param list<array<string, mixed>> $navGroups
     * @return list<array<string, mixed>>
     */
    public static function adminMenu(array $navGroups): array
    {
        $adminPath = (string) env('ADMIN_PATH', 'admin');
        foreach ($navGroups as &$group) {
            if (($group['id'] ?? '') !== 'addons') {
                continue;
            }
            $group['children'][] = [
                'icon' => 'ti-bulb',
                'label' => lang('idelist.admin_title'),
                'url' => core_url($adminPath . '/idelist'),
                'match' => '/' . $adminPath . '/idelist',
            ];
        }
        unset($group);

        return $navGroups;
    }

    /** Modül ayarlardan kapatılmışsa arama/profil entegrasyonu yoktur. */
    private static function moduleOn(): bool
    {
        try {
            $cache = app()?->cache();
            $on = $cache?->get('idelist.enabled');
            if ($on === null) {
                $on = IdelistSetting::isEnabled(true);
                $cache?->set('idelist.enabled', $on, 60);
            }

            return (bool) $on;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Site araması kaynağı ('search.sources').
     *
     * @param array<string, array<string, mixed>> $sources
     * @return array<string, array<string, mixed>>
     */
    public static function searchSources(array $sources): array
    {
        if (!self::moduleOn()) {
            return $sources;
        }
        $sources['ideas'] = [
            'icon' => 'fa-lightbulb',
            'label' => lang('search.type_ideas'),
            'search' => static function (string $query, int $limit, int $offset): array {
                $base = Idea::with(['user', 'category'])
                    ->whereNull('deleted_at')
                    ->where(function ($q) use ($query) {
                        $q->where('title', 'like', "%$query%")
                            ->orWhere('description', 'like', "%$query%");
                    });
                $total = (clone $base)->count();
                $items = (clone $base)->orderByDesc('vote_count')->offset($offset)->limit($limit)->get()
                    ->map(fn (Idea $idea) => [
                        'id' => (int) $idea->id,
                        'title' => $idea->title,
                        'slug' => $idea->slug,
                        'username' => $idea->user->username ?? '',
                        'category_name' => $idea->category->name ?? '',
                        'status' => $idea->status ?? '',
                        'vote_count' => (int) ($idea->vote_count ?? 0),
                        'views_count' => (int) ($idea->views_count ?? 0),
                        'snippet' => mb_substr(strip_tags((string) $idea->description), 0, 200),
                        'created_at' => $idea->created_at?->format('Y-m-d') ?? '',
                        'url' => core_url('idelist/' . rawurlencode((string) $idea->slug)),
                    ])
                    ->all();

                return ['items' => $items, 'total' => $total];
            },
        ];

        return $sources;
    }

    /**
     * Üye profili bölümü ('member.profile_extras'): sayaç, aylık grafik, etkinlik akışı, liste sayfası.
     *
     * @param array<string, array<string, mixed>> $extras
     * @return array<string, array<string, mixed>>
     */
    public static function profileExtras(array $extras): array
    {
        if (!self::moduleOn()) {
            return $extras;
        }
        $extras['ideas'] = [
            'label' => lang('member.contributions_ideas'),
            'icon' => 'fa-lightbulb',
            'count' => static fn (int $userId): int => (int) Idea::where('user_id', $userId)->count(),
            'monthly' => static fn (int $userId, $since) => Idea::where('user_id', $userId)
                ->where('created_at', '>=', $since)
                ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, COUNT(*) as cnt")
                ->groupBy('ym')
                ->get(),
            'stream' => static function (int $userId, int $limit): array {
                $out = [];
                foreach (Idea::where('user_id', $userId)->orderByDesc('created_at')->limit($limit)->get(['id', 'title', 'slug', 'created_at']) as $i) {
                    $out[] = (object) [
                        'kind' => 'idea',
                        'icon' => 'fa-lightbulb',
                        'activity_label' => lang('member.activity_idea'),
                        'title' => $i->title,
                        'url' => core_url('idelist/' . ($i->slug ?? $i->id)),
                        'context' => lang('member.contributions_ideas'),
                        'excerpt' => null,
                        'created_at' => $i->created_at?->format('d.m.Y H:i'),
                        'sort_at' => $i->created_at?->format('Y-m-d H:i:s') ?? '',
                        'type_label' => lang('member.contributions_ideas'),
                    ];
                }

                return $out;
            },
            'list' => static fn (int $userId): array => Idea::where('user_id', $userId)
                ->orderByDesc('created_at')->limit(50)->get(['id', 'title', 'slug', 'vote_count', 'status', 'created_at'])
                ->map(fn ($i) => (object) [
                    'id' => $i->id,
                    'title' => $i->title,
                    'slug' => $i->slug,
                    'vote_count' => $i->vote_count,
                    'status' => $i->status,
                    'created_at' => $i->created_at?->format('Y-m-d H:i:s'),
                    'url' => core_url('idelist/' . ($i->slug ?? $i->id)),
                ])->all(),
            'list_view' => '@Idelist/frontend/member-ideas',
            'list_title' => static fn (string $name): string => lang('member.ideas_page_title', ['name' => $name]),
        ];

        return $extras;
    }
}
