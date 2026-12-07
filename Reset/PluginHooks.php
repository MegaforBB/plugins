<?php

declare(strict_types=1);

namespace Plugins\Reset;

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
            if (($group['id'] ?? '') !== 'tools') {
                continue;
            }
            $group['children'][] = [
                'icon' => 'ti-alert-octagon',
                'label' => lang('admin.menu.reset'),
                'url' => core_url($adminPath . '/reset'),
                'match' => '/' . $adminPath . '/reset',
            ];
        }
        unset($group);

        return $navGroups;
    }
}
