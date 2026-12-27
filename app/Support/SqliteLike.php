<?php

namespace App\Support;

/**
 * The LIKE operator for SQLite. Both texts arrive in lowercase.
 */
class SqliteLike
{
    /** @var array<string, string> */
    private static array $patterns = [];

    public static function matches(string $pattern, string $value, string $escape = ''): bool
    {
        $key = $escape."\0".$pattern;

        if (count(self::$patterns) > 500) {
            self::$patterns = [];
        }

        self::$patterns[$key] ??= self::regex($pattern, $escape);

        return preg_match(self::$patterns[$key], $value) === 1;
    }

    private static function regex(string $pattern, string $escape): string
    {
        $regex = '';
        $escaped = false;

        foreach (mb_str_split($pattern) as $char) {
            if (! $escaped && $escape !== '' && $char === $escape) {
                $escaped = true;

                continue;
            }

            $regex .= match (true) {
                $escaped => preg_quote($char, '/'),
                $char === '%' => '.*',
                $char === '_' => '.',
                default => preg_quote($char, '/'),
            };
            $escaped = false;
        }

        return '/^'.$regex.'$/usD';
    }
}
