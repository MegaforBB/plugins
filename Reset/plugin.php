<?php

declare(strict_types=1);

return [
    'events' => [],
    'actions' => [],
    'filters' => [
        'translator.lines' => [
            [\Plugins\Reset\PluginHooks::class, 'translatorLines'],
        ],
        'admin.menu' => [
            [\Plugins\Reset\PluginHooks::class, 'adminMenu'],
        ],
    ],
];
