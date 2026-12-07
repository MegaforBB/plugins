<?php

declare(strict_types=1);

namespace Plugins\SeoPro;

use Plugins\SeoPro\Services\RobotsService;
use Plugins\SeoPro\Services\SeoResolver;
use Plugins\SeoPro\Services\SeoSettings;
use Plugins\SeoPro\Services\SitemapService;

final class PluginHooks
{
    /** @param array<string, string|int|float> $lines */
    public static function translatorLines(array $lines, string $locale): array
    {
        $file = __DIR__ . '/lang/' . ($locale === 'en' ? 'en' : 'tr') . '.php';
        $extra = is_file($file) ? require $file : [];

        return array_merge($lines, is_array($extra) ? $extra : []);
    }

    /** Her ön yüz sayfasının verisini SEO çözümleyicisinden geçirir (hata → veri aynen döner). */
    public static function viewData(array $data, string $view): array
    {
        return SeoResolver::apply($data, $view);
    }

    public static function adminMenu(array $navGroups): array
    {
        $adminPath = (string) env('ADMIN_PATH', 'admin');
        foreach ($navGroups as &$group) {
            if (($group['id'] ?? '') !== 'addons') {
                continue;
            }
            $group['children'][] = [
                'icon' => 'ti-search',
                'label' => lang('seopro.admin_title'),
                'url' => core_url($adminPath . '/seo'),
                'match' => '/' . $adminPath . '/seo',
            ];
        }
        unset($group);

        return $navGroups;
    }

    /** /sitemap.xml: çekirdek denetleyici bu filtreyi önce sorar; string dönersek onu sunar. */
    public static function sitemapResponse($current, $app = null)
    {
        if (!SeoSettings::enabled() || !SeoSettings::bool('sitemap.enabled', true)) {
            return $current;
        }
        $xml = SitemapService::get('index');

        return $xml ?? $current;
    }

    public static function robotsResponse($current, $app = null)
    {
        if (!SeoSettings::enabled()) {
            return $current;
        }

        return RobotsService::build();
    }
}
