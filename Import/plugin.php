<?php

declare(strict_types=1);

return [
    'events' => [],
    'actions' => [],
    'filters' => [
        'translator.lines' => [
            [\Plugins\Import\PluginHooks::class, 'translatorLines'],
        ],
        'admin.menu' => [
            [\Plugins\Import\PluginHooks::class, 'adminMenu'],
        ],
    ],
];
