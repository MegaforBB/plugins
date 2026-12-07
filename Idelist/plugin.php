<?php

declare(strict_types=1);

return [
    'events' => [],
    'actions' => [],
    'filters' => [
        'translator.lines' => [
            [\Plugins\Idelist\PluginHooks::class, 'translatorLines'],
        ],
        'admin.menu' => [
            [\Plugins\Idelist\PluginHooks::class, 'adminMenu'],
        ],
        'search.sources' => [
            [\Plugins\Idelist\PluginHooks::class, 'searchSources'],
        ],
        'member.profile_extras' => [
            [\Plugins\Idelist\PluginHooks::class, 'profileExtras'],
        ],
    ],
];
