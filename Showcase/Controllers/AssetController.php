<?php

declare(strict_types=1);

namespace Plugins\Showcase\Controllers;

/**
 * Vitrin CSS/JS dosyalarını harici, önbelleklenebilir adresten sunar (/vitrin/varlik/stil?v=…).
 * Neden satır içi değil: çekirdeğin HTML/JS küçültücüsü satır içi betiklerdeki // yorumlarını bozuyor ve 15 KB'lık CSS her sayfaya gömülüyordu.
 * Beyaz liste: yalnız aşağıdaki iki dosya; yol istemciden gelmez.
 */
class AssetController
{
    // Adlar bilerek uzantısız: nginx'in `location ~* \.(css|js)$ { try_files $uri =404; }` kuralı sanal .css/.js adreslerini 404 yapıyordu.
    private const FILES = [
        'stil' => ['showcase.css', 'text/css; charset=utf-8'],
        'betik' => ['showcase.js', 'application/javascript; charset=utf-8'],
    ];

    public function __construct(\Forecor\Core\Application $app)
    {
    }

    public function serve(string $file): string
    {
        if (!isset(self::FILES[$file])) {
            http_response_code(404);

            return '';
        }
        [$real, $mime] = self::FILES[$file];
        $path = dirname(__DIR__) . '/views/' . $real;
        $etag = '"' . md5((string) filemtime($path) . filesize($path)) . '"';
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('ETag: ' . $etag);
        // ?v=<sürüm> verilmişse içerik değişince adres de değişir: uzun süre önbelleğe alınabilir.
        header('Cache-Control: ' . (isset($_GET['v']) ? 'public, max-age=31536000, immutable' : 'public, max-age=300, must-revalidate'));
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);

            return '';
        }
        echo file_get_contents($path);

        return '';
    }

    /** Sayfa şablonlarına verilen sürüm değeri (dosya değişince değişir). */
    public static function version(): string
    {
        $dir = dirname(__DIR__) . '/views/';

        return substr(md5((string) @filemtime($dir . 'showcase.css') . (string) @filemtime($dir . 'showcase.js')), 0, 10);
    }
}
