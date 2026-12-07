<?php

declare(strict_types=1);

return [
    'events' => [],
    'actions' => [],
    'filters' => [
        'translator.lines' => [[\Plugins\Showcase\PluginHooks::class, 'translatorLines']],
        'admin.menu' => [[\Plugins\Showcase\PluginHooks::class, 'adminMenu']],
        'search.sources' => [[\Plugins\Showcase\PluginHooks::class, 'searchSources']],
        'member.profile_extras' => [[\Plugins\Showcase\PluginHooks::class, 'profileExtras']],
    ],
];
