<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * seopro.* ayarları (çekirdek settings tablosu, grup 'seopro'). İstek başına TEK sorgu; yazmada sıfırlanır.
 */
final class SeoSettings
{
    private static ?array $all = null;

    public static function all(): array
    {
        if (self::$all === null) {
            try {
                self::$all = DB::table('settings')->where('key', 'like', 'seopro.%')->pluck('value', 'key')->all();
            } catch (\Throwable $e) {
                self::$all = [];
            }
        }

        return self::$all;
    }

    public static function get(string $key, string $default = ''): string
    {
        $v = self::all()['seopro.' . $key] ?? null;

        return $v === null ? $default : (string) $v;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        return self::get($key, $default ? '1' : '0') === '1';
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, (string) $default);
    }

    public static function set(string $key, string $value): void
    {
        \App\Models\Setting::setValue('seopro.' . $key, $value, 'seopro');
        self::$all = null;
        self::bump();
    }

    /** Ham satırların önbellek sürümü: her SEO kaydında artar (toplu geçersiz kılma). */
    public static function version(): int
    {
        return (int) (app()?->cache()->get('seopro.ver') ?? 1);
    }

    public static function bump(): void
    {
        app()?->cache()->set('seopro.ver', self::version() + 1, 86400 * 30);
    }

    /** Test için istek içi önbelleği sıfırlar. */
    public static function reset(): void
    {
        self::$all = null;
    }

    public static function enabled(): bool
    {
        return self::bool('enabled', true);
    }
}
