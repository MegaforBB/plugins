<?php

/**
 * SeoPro öz-testi (CLI). Saf birim testleri + gerçek forum/konu üzerinde çözümleme sırası, devralma ve güvenlik kuralları.
 * Veri değişiklikleri bir transaction içinde yapılıp GERİ ALINIR; önbellek sürümü sonda artırılır.
 *
 *   php -d extension=pdo_mysql -d extension=mbstring -d extension=openssl -d extension=curl -d extension=fileinfo -d extension=intl tools/seopro-selftest.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
error_reporting(E_ALL & ~E_DEPRECATED);
$basePath = dirname(__DIR__);
define('MEGAFORBB_BASE_PATH', $basePath);
$_SERVER += ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTP_HOST' => 'example.test', 'REMOTE_ADDR' => '127.0.0.1'];
require $basePath . '/Forecor/Core/env.php';
require $basePath . '/Library/vendor/autoload.php';
foreach (['/Forecor/symmod/symfony.php', '/Forecor/laramod/laravel.php'] as $f) {
    require $basePath . $f;
}
$app = new \Forecor\Core\Application($basePath);
app($app);
\App\Services\PluginLoader::loadHooks($basePath, $app->hooks());

use App\Models\Forum;
use App\Models\Topic;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\SeoPro\Models\SeoContentMeta;
use Plugins\SeoPro\Models\SeoForumMeta;
use Plugins\SeoPro\Services\FieldSpec;
use Plugins\SeoPro\Services\RedirectService;
use Plugins\SeoPro\Services\RobotsService;
use Plugins\SeoPro\Services\SeoResolver;
use Plugins\SeoPro\Services\SeoSettings;
use Plugins\SeoPro\Services\VariableEngine;

$fail = 0;
$t = static function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $fail += $ok ? 0 : 1;
};

echo "VariableEngine\n";
$v = ['site_name' => 'Site', 'topic_title' => 'Konu {author}', 'author' => 'HACK', 'excerpt' => str_repeat('kelime ', 40), 'page_n' => 2, 'page_suffix' => ' - Sayfa 2', 'forum_name' => ''];
$t('bilinmeyen değişken silinir', VariableEngine::render('A {nope} B', $v) === 'A B');
$t('değer içindeki {author} genişletilmez (enjeksiyon yok)', !str_contains(VariableEngine::render('{topic_title}', $v), 'HACK'));
$t('boş değişkenin ayraçları temizlenir ({ } değerden atılır)', VariableEngine::render('{topic_title}{sep}{forum_name}{sep}{site_name}', $v, ' - ') === 'Konu author - Site');
$t('page>1 ise sayfa soneki otomatik eklenir', str_ends_with(VariableEngine::render('{site_name}', $v, ' - ', true), 'Sayfa 2'));
$t('{page_suffix} varsa çift eklenmez', substr_count(VariableEngine::render('{site_name}{page_suffix}', $v, ' - ', true), 'Sayfa 2') === 1);
$t('{excerpt_50} kelime sınırında kesilir', mb_strlen(VariableEngine::render('{excerpt_50}', $v)) <= 52);
$t('HTML/BBCode/URL değerden atılır', VariableEngine::clean('<b>a</b> [b]b[/b] https://x.y/z c') === 'a b c');

echo "FieldSpec / RedirectService / RobotsService\n";
[$d, $e] = FieldSpec::collect(FieldSpec::forumTabs(), ['robots_index' => '0', 'sitemap_priority' => '0.7', 'canonical_url' => 'javascript:alert(1)', 'schema_extra' => '{"x":1}', 'redirect_code' => '999', 'title_tpl' => '']);
$t('tri 0 ≠ NULL; boş = devral', $d['robots_index'] === 0 && $d['title_tpl'] === null);
$t('javascript: URL reddedilir', in_array('url:canonical_url', $e, true));
$t('@context olmayan şema reddedilir', in_array('no_context:schema_extra', $e, true));
$t('geçersiz yönlendirme kodu reddedilir', in_array('option:redirect_code', $e, true));
$t('dec aralığı korunur', $d['sitemap_priority'] === 0.7);
$t('safeTarget: site içi yol kabul', RedirectService::safeTarget('/forum/x') === '/forum/x');
$t('safeTarget: // ve dış alan adı reddedilir', RedirectService::safeTarget('//evil.com') === null && RedirectService::safeTarget('https://evil.com/x') === null);
$t('robots: Disallow: / uyarısı', in_array('disallow_all', RobotsService::validate("User-agent: *\nDisallow: /\n"), true));
$r = RobotsService::test("User-agent: *\nDisallow: /private\nAllow: /private/ok\n", '/private/ok/x');
$t('robots test: en uzun kural (Allow) kazanır', $r['allowed'] === true);
$t('robots test: Disallow engeller', RobotsService::test("User-agent: *\nDisallow: /private\n", '/private/a')['allowed'] === false);

echo "Çözümleme (gerçek forum/konu, transaction)\n";
$forum = Forum::query()->whereNull('parent_id')->first();
$topic = $forum ? Topic::query()->where('forum_id', $forum->id)->whereNull('deleted_at')->where('status', Topic::STATUS_PUBLISHED)->where('is_private', 0)->first() : null;
if (!$forum || !$topic) {
    echo "  atlandı: forum + konu gerekir\n";
    exit($fail ? 1 : 0);
}
$topic->load('forum', 'user');
$catId = (int) $forum->category_id;

DB::connection()->beginTransaction();
try {
    DB::table('settings')->updateOrInsert(['key' => 'seopro.force_index'], ['value' => '1', 'group' => 'seopro']);
    DB::table('settings')->updateOrInsert(['key' => 'seopro.enabled'], ['value' => '1', 'group' => 'seopro']);
    DB::table('settings')->updateOrInsert(['key' => 'seopro.safe_mode'], ['value' => '0', 'group' => 'seopro']);
    SeoSettings::reset();
    $ver = 0;
    $run = static function (string $view, array $data, string $uri = '/') use (&$ver) {
        $_SERVER['REQUEST_URI'] = $uri;
        $_GET = [];
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $_GET);
        SeoSettings::reset();
        SeoSettings::bump(); // her denemede önbelleği geçersiz kıl
        $data += ['site_name' => 'Test Site', 'seo_description' => 'Genel açıklama', 'pageTitle' => 'x', 'locale' => 'tr', 'canonical_url' => 'http://example.test' . $uri];

        return SeoResolver::apply($data, $view);
    };
    $fData = ['forum' => $forum, 'parent_forum' => null, 'topics' => [], 'pagination' => ['page' => 1, 'last_page' => 1]];
    $tData = ['topic' => $topic, 'posts' => [], 'currentPage' => 1, 'totalPages' => 1, 'topicTags' => []];

    $o = $run('forum_display', $fData, '/forum/' . $forum->slug);
    $t('forum: varsayılan robots index', str_starts_with(SeoResolver::$last['robots'], 'index,follow'));
    $t('forum: başlıkta forum adı + site adı', str_contains($o['seo_title'], $forum->name) && str_contains($o['seo_title'], 'Test Site'));

    SeoForumMeta::query()->create(['target_type' => 'forum', 'target_id' => $forum->id, 'title_tpl' => 'ÖZEL {forum_name} @ {site_name}', 'meta_desc' => 'Özel forum açıklaması', 'h1' => 'Özel H1', 'intro_html' => '<p onclick="x()">Giriş</p><script>1</script>', 'robots_noarchive' => 1, 'sitemap_priority' => 0.9]);
    $o = $run('forum_display', $fData, '/forum/' . $forum->slug);
    $t('forum satırı: noarchive eklenir', str_contains(SeoResolver::$last['robots'], 'noarchive'));
    $o = $run('forum_display', $fData, '/forum/' . $forum->slug . '?sort=popular&utm_source=x');
    $t('forum satırı: başlık şablonu uygulanır', $o['seo_title'] === 'ÖZEL ' . $forum->name . ' @ Test Site');
    $t('forum satırı: meta açıklama + H1', $o['seo_description'] === 'Özel forum açıklaması' && $o['seo_h1'] === 'Özel H1');
    $t('canonical: sort/utm parametreleri atılır', $o['canonical_url'] === SeoResolver::origin() . '/forum/' . $forum->slug);
    $t('intro: olay işleyici ve script temizlenir', !str_contains($o['seo_intro_html'], 'onclick') && !str_contains($o['seo_intro_html'], 'script') && str_contains($o['seo_intro_html'], 'Giriş'));
    $t('filtre parametreli sayfa noindex,follow', str_starts_with(SeoResolver::$last['robots'], 'noindex'));

    $o = $run('forum_display', ['pagination' => ['page' => 2, 'last_page' => 3], 'totalPages' => 3] + $fData, '/forum/' . $forum->slug . '?page=2');
    $t('sayfa 2: başlıkta Sayfa 2 + canonical ?page=2 + prev/next', str_contains($o['seo_title'], '2') && str_ends_with($o['canonical_url'], '?page=2') && str_contains($o['seo_head_html'], 'rel="prev"') && str_contains($o['seo_head_html'], 'rel="next"'));

    // Kategori satırı: tüm konulara geçer (zincir)
    SeoForumMeta::query()->create(['target_type' => 'category', 'target_id' => $catId, 'noindex_topics' => 1, 'topic_title_tpl' => 'KAT {topic_title}{sep}{site_name}']);
    $o = $run('showthread', $tData, '/topic/' . $topic->id);
    $t('kategori noindex_topics konuya geçer', str_starts_with(SeoResolver::$last['robots'], 'noindex'));
    $t('kategori topic_title_tpl konuya geçer', str_starts_with($o['seo_title'], 'KAT ' . $topic->title));

    // Forum satırı kategoriyi ezer (0 ≠ NULL)
    SeoForumMeta::query()->where('target_type', 'forum')->where('target_id', $forum->id)->update(['noindex_topics' => 0]);
    $run('showthread', $tData, '/topic/' . $topic->id);
    $t('forum noindex_topics=0 kategoriyi ezer (index)', str_starts_with(SeoResolver::$last['robots'], 'index'));
    SeoForumMeta::query()->where('target_type', 'forum')->where('target_id', $forum->id)->update(['noindex_topics' => null]);

    // Konu içerik satırı: açık index, otomasyonu geçer
    $run('showthread', $tData, '/topic/' . $topic->id);
    $t('devralınan noindex yeniden etkin (NULL = devral)', str_starts_with(SeoResolver::$last['robots'], 'noindex'));
    SeoContentMeta::query()->create(['content_type' => 'topic', 'ckey' => (string) $topic->id, 'robots_index' => 1, 'title_tpl' => 'Konuya özel başlık', 'canonical_mode' => 'custom', 'canonical_url' => 'https://baska-alan.com/x']);
    $o = $run('showthread', $tData, '/topic/' . $topic->id);
    $t('konu satırı açık index otomasyonu geçer', str_starts_with(SeoResolver::$last['robots'], 'index'));
    $t('konu satırı başlığı kullanılır', $o['seo_title'] === 'Konuya özel başlık');
    $t('canonical başka alan adına verilemez (güvenli hedef değil)', !str_contains($o['canonical_url'], 'baska-alan'));

    // Gizli konu: açık index bile aşamaz
    $private = clone $topic;
    $private->is_private = 1;
    $run('showthread', ['topic' => $private] + $tData, '/topic/' . $topic->id);
    $t('özel (private) konu açık index olsa da noindex', str_starts_with(SeoResolver::$last['robots'], 'noindex'));

    // XSS / JSON-LD
    $x = clone $topic;
    $x->title = '"><script>alert(1)</script></title>';
    SeoContentMeta::query()->where('content_type', 'topic')->delete();
    SeoForumMeta::query()->where('target_type', 'category')->delete();
    $o = $run('showthread', ['topic' => $x] + $tData, '/topic/' . $topic->id);
    $t('başlıktaki script kaçışlanır', !str_contains($o['seo_head_html'], '<script>alert') && !str_contains($o['seo_head_html'], '</title><script'));
    $t('JSON-LD </script> ile kırılamaz', substr_count($o['seo_head_html'], '</script>') === substr_count($o['seo_head_html'], '<script'));

    // 404
    $o = $run('404', ['pageTitle' => 'Bulunamadı'], '/olmayan-bir-sayfa-xyz');
    $t('404 görünümü noindex', str_starts_with(SeoResolver::$last['robots'], 'noindex'));

    // Login: hard noindex
    $run('login', [], '/login');
    $t('login sayfası noindex,nofollow', SeoResolver::$last['robots'] === 'noindex,nofollow');

    // Güvenli mod
    DB::table('settings')->where('key', 'seopro.safe_mode')->update(['value' => '1']);
    SeoSettings::reset();
    $o = $run('forum_display', $fData, '/forum/' . $forum->slug);
    $t('güvenli mod: seo_head_html üretilmez (eski head)', !isset($o['seo_head_html']));
} catch (\Throwable $e) {
    $t('istisna: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(), false);
} finally {
    DB::connection()->rollBack();
    SeoSettings::reset();
    SeoSettings::bump(); // test sırasında önbelleğe giren satırları geçersiz kıl
}

echo $fail ? "\n$fail test BAŞARISIZ\n" : "\nTümü geçti\n";
exit($fail ? 1 : 0);
