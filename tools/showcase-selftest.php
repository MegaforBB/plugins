<?php

/**
 * Vitrin öz-testi (CLI). Yalnızca Vitrin migrasyonlarını (2 kez: idempotent mi?) çalıştırır, sonra geçit + satın alma
 * mantığını bir transaction içinde dener ve GERİ ALIR (veri kalmaz).
 *
 *   php -d extension=pdo_mysql -d extension=mbstring -d extension=openssl -d extension=curl -d extension=fileinfo tools/showcase-selftest.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$basePath = dirname(__DIR__);
define('MEGAFORBB_BASE_PATH', $basePath);
require $basePath . '/Forecor/Core/env.php';
require $basePath . '/Library/vendor/autoload.php';
foreach (['/Forecor/symmod/symfony.php', '/Forecor/Core/config.php', '/Forecor/laramod/laravel.php'] as $f) {
    if (is_file($basePath . $f)) {
        require $basePath . $f;
    }
}

use App\Models\User;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Services\OrderService;
use Plugins\Showcase\Services\ShowcaseGate;

$pdo = DB::connection()->getPdo();
$fail = 0;
$t = static function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $fail += $ok ? 0 : 1;
};

echo "Migrasyonlar (2 kez)\n";
foreach ([1, 2] as $round) {
    foreach (['2026_10_05_000001_showcase_tables.php', '2026_10_05_000002_showcase_permissions.php'] as $m) {
        $def = require $basePath . '/App/Database/migrations/' . $m;
        try {
            ($def['up'])($pdo);
            $t("$m (tur $round)", true);
        } catch (\Throwable $e) {
            $t("$m (tur $round): " . $e->getMessage(), false);
        }
    }
}
$t('9 tablo + ayar tablosu var', (int) $pdo->query("SHOW TABLES LIKE 'showcase\\_%'")->rowCount() === 10);
$t('izinler tanımlı (8)', (int) $pdo->query("SELECT COUNT(*) FROM permission_definitions WHERE `key` LIKE 'showcase.%'")->fetchColumn() === 8);

echo "Geçit ve satın alma (geri alınır)\n";
// Alıcı/diğer: staff olmayan (bypass izni tohumlanmamış) kullanıcılar; satıcı herkes olabilir.
$plain = User::query()->whereIn('role_id', DB::table('roles')->where('is_staff', 0)->where('id', '!=', 1)->pluck('id'))->orderBy('id')->limit(2)->get();
$seller = User::query()->whereNotIn('id', $plain->pluck('id'))->orderBy('id')->first();
if ($plain->count() < 2 || !$seller) {
    echo "  atlandı: staff olmayan en az 2 kullanıcı + 1 satıcı gerekir
";
    exit($fail ? 1 : 0);
}
[$buyer, $other] = [$plain[0], $plain[1]];

DB::connection()->beginTransaction();
try {
    $mk = static fn (array $o) => Item::query()->create($o + [
        'user_id' => $seller->id, 'type' => 'plugin', 'slug' => 'selftest-' . bin2hex(random_bytes(4)), 'title' => 'T', 'summary' => 's',
        'status' => 'published', 'gate' => 'login', 'published_at' => now(),
    ]);
    $ver = static function (Item $i) {
        $id = DB::table('showcase_versions')->insertGetId(['item_id' => $i->id, 'user_id' => $i->user_id, 'version' => '1.0.0', 'file_stored' => 'sc_' . str_repeat('a', 32) . '.bin', 'status' => 'published']);
        $i->forceFill(['latest_version_id' => $id])->save();
    };

    $free = $mk(['gate' => 'none']);
    $t('versiyonsuz öğe indirilemez', ShowcaseGate::check($other, $free)['need'] === 'unavailable');
    $ver($free);
    $t('gate=none misafir indirir', ShowcaseGate::check(null, $free)['ok'] === true);

    $login = $mk(['gate' => 'login']);
    $ver($login);
    $t('gate=login misafir reddedilir', ShowcaseGate::check(null, $login)['need'] === 'login');
    $t('gate=login üye indirir', ShowcaseGate::check($other, $login)['ok'] === true);
    $t('sahibi indirir', ShowcaseGate::check($seller, $login)['need'] === 'owner');

    $react = $mk(['gate' => 'react']);
    $ver($react);
    $t('gate=react tepkisiz reddedilir', ShowcaseGate::check($other, $react)['need'] === 'react');
    DB::table('showcase_reactions')->insert(['item_id' => $react->id, 'user_id' => $other->id, 'type' => 'like']);
    $t('gate=react tepkiyle açılır', ShowcaseGate::check($other, $react)['ok'] === true);

    $cm = $mk(['gate' => 'comment']);
    $ver($cm);
    DB::table('showcase_reviews')->insert(['item_id' => $cm->id, 'user_id' => $other->id, 'rating' => 5, 'body' => 'kısa', 'status' => 'visible']);
    $t('gate=comment çok kısa yorumla geçilemez', ShowcaseGate::check($other, $cm)['need'] === 'comment');
    DB::table('showcase_reviews')->where('item_id', $cm->id)->update(['body' => 'Yeterince uzun bir yorum metni']);
    $t('gate=comment uzun yorumla açılır', ShowcaseGate::check($other, $cm)['ok'] === true);

    $either = $mk(['gate' => 'react_or_comment']);
    $ver($either);
    $t('react_or_comment need=either', ShowcaseGate::check($buyer, $either)['need'] === 'either');

    $paid = $mk(['gate' => 'none', 'price_cents' => 50, 'currency' => 'POINTS', 'purchase_mode' => 'points']);
    $ver($paid);
    $t('ücretli: gate none olsa da satın alma ister', ShowcaseGate::check($buyer, $paid)['need'] === 'purchase');

    // Puan akışı
    $p0 = (int) DB::table('users')->where('id', $buyer->id)->value('reward_points');
    $s0 = (int) DB::table('users')->where('id', $seller->id)->value('reward_points');
    DB::table('users')->where('id', $buyer->id)->update(['reward_points' => 30]);
    $r = OrderService::buyWithPoints($buyer->fresh(), $paid->fresh());
    $t('yetersiz bakiye reddedilir', $r['ok'] === false && ($r['error'] ?? '') === 'funds');
    $t('reddedilince bakiye değişmez', (int) DB::table('users')->where('id', $buyer->id)->value('reward_points') === 30);

    DB::table('users')->where('id', $buyer->id)->update(['reward_points' => 80]);
    DB::table('users')->where('id', $seller->id)->update(['reward_points' => 10]);
    $r = OrderService::buyWithPoints($buyer->fresh(), $paid->fresh());
    $t('yeterli bakiyeyle satın alma', $r['ok'] === true);
    $t('alıcıdan 50 düştü', (int) DB::table('users')->where('id', $buyer->id)->value('reward_points') === 30);
    $t('satıcıya 50 eklendi', (int) DB::table('users')->where('id', $seller->id)->value('reward_points') === 60);
    $t('satın alınca indirme açılır', ShowcaseGate::check($buyer->fresh(), $paid->fresh())['ok'] === true);
    $r2 = OrderService::buyWithPoints($buyer->fresh(), $paid->fresh());
    $t('ikinci satın alma çift ödeme yapmaz', ($r2['error'] ?? '') === 'owned' && (int) DB::table('users')->where('id', $buyer->id)->value('reward_points') === 30);
    $t('kendi ürününü alamaz', OrderService::buyWithPoints($seller->fresh(), $paid->fresh())['error'] === 'self');

    $order = \Plugins\Showcase\Models\Order::query()->where('item_id', $paid->id)->first();
    $t('iade başarılı', OrderService::refund($order) === true);
    $t('iadede alıcıya 50 geri', (int) DB::table('users')->where('id', $buyer->id)->value('reward_points') === 80);
    $t('iadede satıcıdan 50 alındı', (int) DB::table('users')->where('id', $seller->id)->value('reward_points') === 10);
    $t('çift iade olmaz', OrderService::refund($order->fresh()) === false);
    $t('iade sonrası indirme kapanır', ShowcaseGate::check($buyer->fresh(), $paid->fresh())['need'] === 'purchase');
    unset($p0, $s0);

    $dirty = '<p onclick="x()">a</p><iframe src="//e"></iframe><script>1</script><input value=1><a href="javascript:alert(1)">x</a>';
    $clean = \Plugins\Showcase\Services\ShowcaseService::cleanHtml($dirty);
    $t('cleanHtml iframe/script/input/onclick temizler', !preg_match('/iframe|<script|<input|onclick/i', $clean));
    $t('safeUrl javascript: reddeder', \Plugins\Showcase\Services\ShowcaseService::safeUrl('javascript:alert(1)') === '' && \Plugins\Showcase\Services\ShowcaseService::safeUrl('https://a.b/c') !== '');
} catch (\Throwable $e) {
    $t('istisna: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(), false);
} finally {
    DB::connection()->rollBack();
}

echo $fail ? "\n$fail test BAŞARISIZ\n" : "\nTümü geçti\n";
exit($fail ? 1 : 0);
