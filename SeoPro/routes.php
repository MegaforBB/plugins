<?php

declare(strict_types=1);

/**
 * @var \Forecor\Core\Router $router
 */

$c = 'Plugins\\SeoPro\\Controllers\\';
$admin = env('ADMIN_PATH', 'admin');
$a = $c . 'Admin\\SeoAdminController@';
$b = '/' . $admin . '/seo';

// Yönetim her zaman kayıtlı (eklenti ayardan kapatılsa da panel erişilebilir kalır).
$router->get($b, $a . 'general');
$router->post($b, $a . 'generalSave');
$router->get($b . '/templates', $a . 'templates');
$router->post($b . '/templates', $a . 'templatesSave');
$router->get($b . '/forums', $a . 'forums');
$router->post($b . '/forums/bulk', $a . 'forumsBulk');
$router->get($b . '/forums/{type}/{id}', $a . 'forumForm');
$router->post($b . '/forums/{type}/{id}', $a . 'forumSave');
$router->post($b . '/forums/{type}/{id}/reset', $a . 'forumReset');
$router->get($b . '/content', $a . 'content');
$router->get($b . '/content/{type}/{key}', $a . 'contentForm');
$router->post($b . '/content/{type}/{key}', $a . 'contentSave');
$router->get($b . '/sitemap', $a . 'sitemap');
$router->post($b . '/sitemap', $a . 'sitemapSave');
$router->get($b . '/robots', $a . 'robots');
$router->post($b . '/robots', $a . 'robotsSave');
$router->get($b . '/redirects', $a . 'redirects');
$router->post($b . '/redirects', $a . 'redirectAdd');
$router->post($b . '/redirects/{id}/delete', $a . 'redirectDelete');
$router->post($b . '/redirects/{id}/toggle', $a . 'redirectToggle');
$router->get($b . '/404', $a . 'log404');
$router->post($b . '/404/clear', $a . 'log404Clear');
$router->post($b . '/404/{id}/redirect', $a . 'log404Redirect');
$router->post($b . '/404/{id}/ignore', $a . 'log404Ignore');
$router->get($b . '/audit', $a . 'audit');
$router->post($b . '/audit/run', $a . 'auditRun');
$router->get($b . '/import', $a . 'importPage');
$router->get($b . '/export', $a . 'export');
$router->post($b . '/import', $a . 'import');
$router->get($b . '/tools', $a . 'tools');

if (!\Plugins\SeoPro\Services\SeoSettings::enabled()) {
    return;
}
$router->get('/sitemap-{part}.xml', $c . 'SitemapController@part');
$router->get('/sitemap-{part}.xml.gz', $c . 'SitemapController@partGz');
