<?php

declare(strict_types=1);

/**
 * @var \Forecor\Core\Router $router
 */

use Plugins\Showcase\Models\Setting;

$enabled = app()?->cache()->get('showcase.enabled');
if ($enabled === null) {
    $enabled = Setting::enabled();
    app()?->cache()->set('showcase.enabled', $enabled, 60);
}

$c = 'Plugins\\Showcase\\Controllers\\';
$admin = env('ADMIN_PATH', 'admin');
$adm = $c . 'Admin\\ShowcaseAdminController@';

// Yönetim her zaman erişilebilir (modül kapalıyken tekrar açabilmek için).
$router->get('/' . $admin . '/vitrin', $adm . 'index');
$router->post('/' . $admin . '/vitrin/{id}/approve', $adm . 'approve');
$router->post('/' . $admin . '/vitrin/{id}/reject', $adm . 'reject');
$router->post('/' . $admin . '/vitrin/{id}/feature', $adm . 'feature');
$router->post('/' . $admin . '/vitrin/{id}/delete', $adm . 'destroy');
$router->post('/' . $admin . '/vitrin/versions/{id}/decide', $adm . 'decideVersion');
$router->get('/' . $admin . '/vitrin/categories', $adm . 'categories');
$router->post('/' . $admin . '/vitrin/categories', $adm . 'categoryStore');
$router->post('/' . $admin . '/vitrin/categories/{id}', $adm . 'categoryUpdate');
$router->post('/' . $admin . '/vitrin/categories/{id}/delete', $adm . 'categoryDelete');
$router->get('/' . $admin . '/vitrin/settings', $adm . 'settings');
$router->post('/' . $admin . '/vitrin/settings', $adm . 'settingsSave');
$router->get('/' . $admin . '/vitrin/orders', $adm . 'orders');
$router->post('/' . $admin . '/vitrin/orders/{id}/refund', $adm . 'refund');
$router->get('/' . $admin . '/vitrin/reports', $adm . 'reports');
$router->post('/' . $admin . '/vitrin/reports/{id}/resolve', $adm . 'resolveReport');

if (!$enabled) {
    $router->get('/vitrin', $c . 'ShowcaseController@disabled');
    $router->get('/vitrin/{*path}', $c . 'ShowcaseController@disabled');
    $router->post('/vitrin/{*path}', $c . 'ShowcaseController@disabled');
    return;
}

// Sabit yollar {slug} jokerinden ÖNCE kaydedilir (ShowcaseService::RESERVED ile aynı sözcükler).
$router->get('/vitrin', $c . 'ShowcaseController@index');
$router->get('/vitrin/yeni', $c . 'ShowcaseController@create');
$router->post('/vitrin', $c . 'ShowcaseController@store');
$router->get('/vitrin/panelim', $c . 'ShowcaseController@panel');
$router->get('/vitrin/kullanici/{username}', $c . 'ShowcaseController@userItems');
$router->post('/vitrin/siparis/{id}/karar', $c . 'OrderController@decide');
$router->post('/vitrin/yorum/{id}/sil', $c . 'ReviewController@destroy');
$router->post('/vitrin/yorum/{id}/yanit', $c . 'ReviewController@reply');

$router->get('/vitrin/varlik/{file}', $c . 'AssetController@serve');
$router->get('/vitrin/{slug}', $c . 'ShowcaseController@show');
$router->get('/vitrin/{slug}/indir/{versionId}', $c . 'DownloadController@download');
$router->get('/vitrin/{slug}/duzenle', $c . 'ShowcaseController@edit');
$router->post('/vitrin/{slug}/duzenle', $c . 'ShowcaseController@update');
$router->post('/vitrin/{slug}/gonder', $c . 'ShowcaseController@submit');
$router->post('/vitrin/{slug}/arsivle', $c . 'ShowcaseController@archive');
$router->get('/vitrin/{slug}/surum', $c . 'VersionController@form');
$router->post('/vitrin/{slug}/surum', $c . 'VersionController@store');
$router->post('/vitrin/{slug}/surum/{versionId}/sil', $c . 'VersionController@destroy');
$router->post('/vitrin/{slug}/ekran', $c . 'VersionController@shotStore');
$router->post('/vitrin/{slug}/ekran/{shotId}/sil', $c . 'VersionController@shotDestroy');
$router->post('/vitrin/{slug}/tepki', $c . 'ReviewController@react');
$router->post('/vitrin/{slug}/yorum', $c . 'ReviewController@store');
$router->post('/vitrin/{slug}/rapor', $c . 'ReviewController@report');
$router->post('/vitrin/{slug}/satin-al', $c . 'OrderController@buy');

$router->get('/member/{username}/vitrin', $c . 'MemberShowcaseController@items');
