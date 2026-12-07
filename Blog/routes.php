<?php

declare(strict_types=1);

/**
 * @var \Forecor\Core\Router $router
 */

use Plugins\Blog\Models\Setting;

$enabled = app()?->cache()->get('blog.enabled');
if ($enabled === null) {
    $enabled = Setting::enabled();
    app()?->cache()->set('blog.enabled', $enabled, 60);
}

$c = 'Plugins\\Blog\\Controllers\\';
$admin = env('ADMIN_PATH', 'admin');
$adm = $c . 'Admin\\BlogAdminController@';

// Yönetim her zaman erişilebilir (modül kapalıyken tekrar açabilmek için).
$router->get('/' . $admin . '/blog', $adm . 'dashboard');
$router->get('/' . $admin . '/blog/posts', $adm . 'posts');
$router->post('/' . $admin . '/blog/posts/bulk', $adm . 'postsBulk');
$router->post('/' . $admin . '/blog/posts/{id}/toggle', $adm . 'postToggle');
$router->post('/' . $admin . '/blog/posts/{id}/status', $adm . 'postStatus');
$router->get('/' . $admin . '/blog/categories', $adm . 'categories');
$router->post('/' . $admin . '/blog/categories', $adm . 'categoryStore');
$router->post('/' . $admin . '/blog/categories/{id}', $adm . 'categoryUpdate');
$router->post('/' . $admin . '/blog/categories/{id}/delete', $adm . 'categoryDelete');
$router->get('/' . $admin . '/blog/tags', $adm . 'tags');
$router->post('/' . $admin . '/blog/tags/cleanup', $adm . 'tagCleanup');
$router->post('/' . $admin . '/blog/tags/{id}', $adm . 'tagUpdate');
$router->post('/' . $admin . '/blog/tags/{id}/delete', $adm . 'tagDelete');
$router->get('/' . $admin . '/blog/comments', $adm . 'comments');
$router->post('/' . $admin . '/blog/comments/bulk', $adm . 'commentsBulk');
$router->get('/' . $admin . '/blog/settings', $adm . 'settings');
$router->post('/' . $admin . '/blog/settings', $adm . 'settingsSave');
$router->post('/' . $admin . '/blog/tools', $adm . 'tools');

if (!$enabled) {
    $router->get('/blog', $c . 'BlogController@disabled');
    $router->get('/blog/{*path}', $c . 'BlogController@disabled');
    $router->post('/blog/{*path}', $c . 'BlogController@disabled');
    return;
}

// Yeni başlangıç yazı grupları (güncellemeyle gelen): saatte en çok bir kez kontrol edilir, her grup bir kez eklenir.
try {
    if (!app()?->cache()->get('blog.seed_checked')) {
        \Plugins\Blog\Services\SeedService::runOnce();
        app()?->cache()->set('blog.seed_checked', 1, 3600);
    }
} catch (\Throwable $e) {
    error_log('[blog seed] ' . $e->getMessage());
}

// Sabit yollar {slug} jokerinden ÖNCE kaydedilir (BlogService::RESERVED ile aynı sözcükler).
$router->get('/blog', $c . 'BlogController@index');
$router->get('/blog/feed', $c . 'BlogController@feed');
$router->get('/blog/yaz', $c . 'BlogController@create');
$router->post('/blog', $c . 'BlogController@store');
$router->get('/blog/yazilarim', $c . 'BlogController@mine');
$router->get('/blog/kategori/{slug}', $c . 'BlogController@category');
$router->get('/blog/etiket/{slug}', $c . 'BlogController@tag');
$router->get('/blog/arsiv/{ym}', $c . 'BlogController@archive');
$router->get('/blog/yazar/{username}', $c . 'BlogController@author');
$router->post('/blog/yorum/{id}/sil', $c . 'CommentController@destroy');
$router->post('/blog/yorum/{id}/karar', $c . 'CommentController@decide');
$router->get('/blog/varlik/{file}', $c . 'AssetController@serve');

$router->get('/blog/{slug}', $c . 'BlogController@show');
$router->get('/blog/{slug}/duzenle', $c . 'BlogController@edit');
$router->post('/blog/{slug}/duzenle', $c . 'BlogController@update');
$router->post('/blog/{slug}/sil', $c . 'BlogController@destroy');
$router->post('/blog/{slug}/gonder', $c . 'BlogController@submit');
$router->post('/blog/{slug}/begen', $c . 'CommentController@like');
$router->post('/blog/{slug}/yorum', $c . 'CommentController@store');

$router->get('/member/{username}/blog', $c . 'MemberBlogController@posts');
