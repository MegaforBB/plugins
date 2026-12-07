<?php

declare(strict_types=1);

return [
    'events' => [],
    'actions' => [],
    'filters' => [
        // Öncelik 15: SeoPro'dan (20) önce çalışır; SeoPro blog değerlerini taban olarak alır.
        'layout.view_data' => [[\Plugins\Blog\PluginHooks::class, 'viewData', 15]],
        'translator.lines' => [[\Plugins\Blog\PluginHooks::class, 'translatorLines']],
        'admin.menu' => [[\Plugins\Blog\PluginHooks::class, 'adminMenu']],
        'search.sources' => [[\Plugins\Blog\PluginHooks::class, 'searchSources']],
        'member.profile_extras' => [[\Plugins\Blog\PluginHooks::class, 'profileExtras']],
    ],
];
