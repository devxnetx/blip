<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Setting extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = self::query()->where('key', $key)->value('value');

        return is_string($value) ? $value : $default;
    }

    public static function put(string $key, string $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function enabled(string $key, bool $default = true): bool
    {
        $value = self::get($key);

        if ($value === null) {
            return $default;
        }

        return $value === '1';
    }

    public static function daysAhead(): int
    {
        $raw = self::get('import_days_ahead');
        $days = $raw === null ? (int) config('blip.eventibg_days', 14) : (int) $raw;

        return max(1, min(90, $days > 0 ? $days : 14));
    }

    public static function discordEveryHours(): int
    {
        return self::boundedHours('discord_live_every_hours', 3, 24);
    }

    public static function discordAheadHours(): int
    {
        return self::boundedHours('discord_live_ahead_hours', 3, 48);
    }

    private static function boundedHours(string $key, int $default, int $max): int
    {
        $raw = self::get($key);
        $hours = $raw === null ? $default : (int) $raw;

        return max(1, min($max, $hours > 0 ? $hours : $default));
    }

    public static function importUntil(): Carbon
    {
        return now('Europe/Sofia')->startOfDay()->addDays(self::daysAhead())->utc();
    }

    public static function offensiveList(): string
    {
        return trim((string) (self::get('offensive_words') ?? ''));
    }

    /**
     * @return list<string>
     */
    public static function offensiveWords(): array
    {
        $words = [];

        foreach (explode(',', self::offensiveList()) as $part) {
            $word = trim(preg_replace('/\s+/u', ' ', mb_strtolower($part)) ?? '');
            if ($word !== '') {
                $words[$word] = $word;
            }
        }

        return array_values($words);
    }

    public static function flagsOffensive(string $text): bool
    {
        $haystack = trim(preg_replace('/\s+/u', ' ', mb_strtolower($text)) ?? '');
        if ($haystack === '') {
            return false;
        }

        foreach (self::offensiveWords() as $word) {
            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/u';
            if (preg_match($pattern, $haystack) === 1) {
                return true;
            }
        }

        return false;
    }
}
