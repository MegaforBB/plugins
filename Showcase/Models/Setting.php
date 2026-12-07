<?php

declare(strict_types=1);

namespace Plugins\Showcase\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'showcase_settings';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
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

    public static function set(string $key, string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        self::$all = null;
    }

    public static function enabled(): bool
    {
        return self::get('module_enabled', '1') === '1';
    }
}
