<?php

declare(strict_types=1);

/**
 * @var \Forecor\Core\Router $router
 */

use Plugins\Idelist\Models\IdelistSetting;

$enabled = app()?->cache()->get('idelist.enabled');
if ($enabled === null) {
    $enabled = IdelistSetting::isEnabled(true);
    app()?->cache()->set('idelist.enabled', $enabled, 60);
}

$ctl = 'Plugins\\Idelist\\Controllers\\';

if (!$enabled) {
    $router->get('/idelist', $ctl . 'IdeaController@disabled');
    $router->get('/idelist/{*path}', $ctl . 'IdeaController@disabled');
    $router->post('/idelist/{*path}', $ctl . 'IdeaController@disabled');
    return;
}

$admin = env('ADMIN_PATH', 'admin');
$adm = $ctl . 'Admin\\';

// Admin
$router->get('/' . $admin . '/idelist', $adm . 'IdeaAdminController@index');
$router->get('/' . $admin . '/idelist/{id}/status', $adm . 'IdeaAdminController@editStatus');
$router->post('/' . $admin . '/idelist/{id}/status', $adm . 'IdeaAdminController@updateStatus');
$router->post('/' . $admin . '/idelist/{id}/delete', $adm . 'IdeaAdminController@destroy');
$router->post('/' . $admin . '/idelist/{id}/pin', $adm . 'IdeaAdminController@togglePin');
$router->get('/' . $admin . '/idelist/categories', $adm . 'CategoryAdminController@index');
$router->post('/' . $admin . '/idelist/categories', $adm . 'CategoryAdminController@store');
$router->post('/' . $admin . '/idelist/categories/{id}', $adm . 'CategoryAdminController@update');
$router->post('/' . $admin . '/idelist/categories/{id}/delete', $adm . 'CategoryAdminController@destroy');
$router->get('/' . $admin . '/idelist/settings', $adm . 'SettingsAdminController@index');
$router->post('/' . $admin . '/idelist/settings', $adm . 'SettingsAdminController@update');
$router->get('/' . $admin . '/idelist/statuses', $adm . 'StatusAdminController@index');
$router->post('/' . $admin . '/idelist/statuses', $adm . 'StatusAdminController@store');
$router->post('/' . $admin . '/idelist/statuses/{id}', $adm . 'StatusAdminController@update');
$router->post('/' . $admin . '/idelist/statuses/{id}/delete', $adm . 'StatusAdminController@destroy');

// Public
$router->get('/idelist', $ctl . 'IdeaController@index');
$router->get('/idelist/create', $ctl . 'IdeaController@create');
$router->post('/idelist', $ctl . 'IdeaController@store');
$router->get('/idelist/{slug}', $ctl . 'IdeaController@show');
$router->get('/idelist/user/{username}', $ctl . 'IdeaController@userIdeas');
$router->get('/idelist/{slug}/edit', $ctl . 'IdeaController@edit');
$router->post('/idelist/{slug}/edit', $ctl . 'IdeaController@update');
$router->post('/idelist/{slug}/delete', $ctl . 'IdeaController@destroy');
$router->post('/idelist/{ideaId}/vote', $ctl . 'VoteController@vote');
$router->post('/idelist/{ideaId}/unvote', $ctl . 'VoteController@unvote');
$router->post('/idelist/{ideaId}/comments', $ctl . 'CommentController@store');
$router->post('/idelist/comments/{commentId}/edit', $ctl . 'CommentController@update');
$router->post('/idelist/comments/{commentId}/delete', $ctl . 'CommentController@destroy');

// Profil: /member/{kullanıcı}/ideas
$router->get('/member/{username}/ideas', $ctl . 'MemberIdeasController@ideas');
