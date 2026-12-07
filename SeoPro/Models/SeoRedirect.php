<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Models;

use Illuminate\Database\Eloquent\Model;

class SeoRedirect extends Model
{
    protected $table = 'seo_redirects';
    protected $guarded = ['id'];

    public const CODES = [301, 302, 307, 308, 410];
    public const MATCH_TYPES = ['exact', 'prefix', 'regex'];

    /** Yolu normalleştirir (başta tek /, sorgu dizgesiz, sonda / yok, küçük harf değil: yollar büyük/küçük harf duyarlıdır). */
    public static function normalize(string $path): string
    {
        $path = (string) parse_url(trim($path), PHP_URL_PATH);
        $path = '/' . ltrim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public static function hashOf(string $normalizedPath): string
    {
        return md5($normalizedPath);
    }
}
