<?php

namespace App\Support;

/**
 * The ticket sellers also sell for other countries. The address search knows Bulgaria only, so „Live in Berlin“ was
 * put near Pernik.
 */
class Abroad
{
    private const CITIES = 'berlin|берлин|munich|мюнхен|frankfurt|франкфурт|hamburg|хамбург|vienna|wien|виена|london|лондон|paris|париж|belgrade|beograd|белград|athens|атина|thessaloniki|солун|istanbul|истанбул|bucharest|букурещ|costinesti|skopje|скопие|brussels|брюксел|amsterdam|амстердам|madrid|мадрид|barcelona|барселона|milan|милано|rome|рим|zurich|цюрих|prague|прага|budapest|будапеща|cyprus|кипър|limassol|лимасол|chicago|чикаго|new york|ню йорк|dubai|дубай';

    /**
     * True when the name ends with a foreign city. „От Виена до Ню Йорк“ is a concert in Razgrad, so „до“ does not count.
     */
    public static function named(string $title): bool
    {
        return preg_match('/(?:(?:^|\s)[-–—|@,]\s*|\b(?:live\s+in|in)\s+|(?:^|\s)в\s+|\brun\s+(?:kids\s+)?)(?:'.self::CITIES.')(?:\s*,?\s*20\d\d)?\s*$/ui', trim($title)) === 1;
    }
}
