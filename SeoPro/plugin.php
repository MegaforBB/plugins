<?php

declare(strict_types=1);

return [
    'events' => [],
    'actions' => [],
    'filters' => [
        // Öncelik 20: diğer eklentilerin layout.view_data değişikliklerinden SONRA çalışır.
        'layout.view_data' => [[\Plugins\SeoPro\PluginHooks::class, 'viewData', 20]],
        'translator.lines' => [[\Plugins\SeoPro\PluginHooks::class, 'translatorLines']],
        'admin.menu' => [[\Plugins\SeoPro\PluginHooks::class, 'adminMenu']],
        'seo.sitemap_response' => [[\Plugins\SeoPro\PluginHooks::class, 'sitemapResponse']],
        'seo.robots_response' => [[\Plugins\SeoPro\PluginHooks::class, 'robotsResponse']],
    ],
];
