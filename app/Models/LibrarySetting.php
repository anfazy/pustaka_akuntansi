<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class LibrarySetting extends Model
{
    public const KEY_LATE_FINE_UMUM = 'late_fine_umum';

    public const KEY_LATE_FINE_TA = 'late_fine_ta';

    public const KEY_LOST_FINE_TA_PKL = 'lost_fine_ta_pkl';

    public const DEFAULT_LATE_FINE_UMUM = 200;

    public const DEFAULT_LATE_FINE_TA = 300;

    public const DEFAULT_LOST_FINE_TA_PKL = 200000;

    private const CACHE_KEY = 'library_settings.all';

    protected $fillable = [
        'key',
        'value',
        'label',
    ];

    /**
     * Ambil seluruh pengaturan sebagai array key => value dengan cache.
     *
     * @return array<string, string>
     */
    public static function getAllCached(): array
    {
        try {
            if (! Schema::hasTable('library_settings')) {
                return [];
            }

            return Cache::rememberForever(self::CACHE_KEY, function (): array {
                return static::query()->pluck('value', 'key')->toArray();
            });
        } catch (\Throwable) {
            return [];
        }
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function getInt(string $key, int $default): int
    {
        $settings = static::getAllCached();
        if (! array_key_exists($key, $settings)) {
            return $default;
        }

        return max(0, (int) $settings[$key]);
    }

    public static function setValue(string $key, string|int $value, ?string $label = null): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            array_filter([
                'value' => (string) $value,
                'label' => $label,
            ], fn ($v) => $v !== null)
        );

        static::clearCache();
    }

    public static function getLateFineUmum(): int
    {
        return static::getInt(self::KEY_LATE_FINE_UMUM, self::DEFAULT_LATE_FINE_UMUM);
    }

    public static function getLateFineTa(): int
    {
        return static::getInt(self::KEY_LATE_FINE_TA, self::DEFAULT_LATE_FINE_TA);
    }

    public static function getLostFineTaPkl(): int
    {
        return static::getInt(self::KEY_LOST_FINE_TA_PKL, self::DEFAULT_LOST_FINE_TA_PKL);
    }
}
