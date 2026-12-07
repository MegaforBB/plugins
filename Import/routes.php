<?php

declare(strict_types=1);

/**
 * @var \Forecor\Core\Router $router
 */

$adminPath = env('ADMIN_PATH', 'admin');

$router->get('/' . $adminPath . '/import', 'Plugins\\Import\\AdminImportController@index');
$router->post('/' . $adminPath . '/import/test-connection', 'Plugins\\Import\\AdminImportController@testSourceConnection');
$router->post('/' . $adminPath . '/import/clear-connection', 'Plugins\\Import\\AdminImportController@clearSourceConnection');
$router->post('/' . $adminPath . '/import/run-step', 'Plugins\\Import\\AdminImportController@runStep');
$router->post('/' . $adminPath . '/import/reset', 'Plugins\\Import\\AdminImportController@resetImport');
