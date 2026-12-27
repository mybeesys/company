<?php

declare(strict_types=1);

namespace Modules\Establishment\Services;

use Modules\General\Models\Setting;

/**
 * Company-wide POS business-day window.
 * Default business day rolls at 04:00 Asia/Riyadh: 04:00 → next day 04:00.
 */
final class PosSettings
{
    public const KEY = 'pos_settings';

    public const TIMEZONE = 'Asia/Riyadh';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'timezone' => self::TIMEZONE,
            'day_start_time' => '04:00',
            'day_end_time' => '04:00',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        $raw = Setting::query()->where('key', self::KEY)->value('value');
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];

        return self::normalize(is_array($decoded) ? $decoded : []);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function save(array $input): array
    {
        $normalized = self::normalize($input);

        Setting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => json_encode($normalized, JSON_UNESCAPED_UNICODE)]
        );

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $defaults = self::defaults();
        $merged = array_replace($defaults, array_intersect_key($input, $defaults));
        $merged['timezone'] = self::TIMEZONE;
        $merged['day_start_time'] = self::time((string) $merged['day_start_time'], '04:00');
        $merged['day_end_time'] = self::time((string) $merged['day_end_time'], '04:00');

        return $merged;
    }

    public static function configured(): bool
    {
        $raw = Setting::query()->where('key', self::KEY)->value('value');

        return is_string($raw) && $raw !== '';
    }

    private static function time(string $value, string $fallback): string
    {
        $value = trim($value);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value) === 1) {
            return $value;
        }

        return $fallback;
    }
}
