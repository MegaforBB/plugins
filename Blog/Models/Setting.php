<?php

declare(strict_types=1);

namespace Plugins\Blog\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'blog_settings';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $fillable = ['key', 'value'];

    /** İstek içi önbellek: sayfa başına tek sorgu. */
    private static ?array $all = null;

    public static function every(): array
    {
        if (self::$all === null) {
            try {
                self::$all = static::query()->pluck('value', 'key')->all();
            } catch (\Throwable $e) {
                self::$all = [];
            }
        }

        return self::$all;
    }

    public static function get(string $key, string $default = ''): string
    {
        return (string) (self::every()[$key] ?? $default);
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, (string) $default);
    }

    public static function flag(string $key, bool $default = true): bool
    {
        return self::get($key, $default ? '1' : '0') === '1';
    }

    public static function set(string $key, string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        self::$all = null;
    }

    public static function enabled(): bool
    {
        // Güncellemeyle gelen yeni eklenti, yönetici açana kadar kapalıdır (var olan /blog sayfalarını gölgelemesin).
        return self::flag('module_enabled', false);
    }
}
