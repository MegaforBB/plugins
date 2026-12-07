<?php

declare(strict_types=1);

/**
 * @var \Forecor\Core\Router $router
 */

$adminPath = env('ADMIN_PATH', 'admin');

$router->get('/' . $adminPath . '/reset', 'Plugins\\Reset\\AdminResetController@index');
$router->post('/' . $adminPath . '/reset/execute', 'Plugins\\Reset\\AdminResetController@execute');
