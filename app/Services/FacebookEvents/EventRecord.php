<?php

namespace App\Services\FacebookEvents;

use App\Support\ShowLength;
use Illuminate\Support\Carbon;

class EventRecord
{
    private const ZONE = 'Europe/Sofia';

    /**
     * @param  array<string, mixed>  $data  The answer for one event
     * @param  array<string, mixed>  $listed  The row of the same event in a list
     */
    public static function from(array $data, array $listed = []): ?ParsedEvent
    {
        $event = is_array($data['event'] ?? null) ? $data['event'] : [];
        $schedule = is_array($data['schedule'] ?? null) ? $data['schedule'] : [];
        $location = is_array($data['location'] ?? null) ? $data['location'] : [];
        $id = (string) ($event['eventId'] ?? $listed['id'] ?? '');
        $title = self::short(self::title(self::text($event['name'] ?? $listed['name'] ?? '')));
        $startsAt = self::moment($event['startAt'] ?? $schedule['startAt'] ?? $listed['start'] ?? null);

        if (preg_match('/^\d{5,40}$/', $id) !== 1 || $title === '' || $startsAt === null) {
            return null;
        }

        $description = mb_substr(self::description(self::text($event['description'] ?? '')), 0, 5000);
        $image = self::text($event['coverPhotoUrl'] ?? '') ?: self::text($listed['image'] ?? '');
        $online = ($event['isOnline'] ?? false) === true || preg_match('/(?<!\p{L})(online|онлайн|zoom)(?!\p{L})/ui', self::text($location['name'] ?? '')) === 1;

        return new ParsedEvent(
            $id,
            $title,
            $startsAt,
            self::endsAt($startsAt, $event, $schedule),
            'https://www.facebook.com/events/'.$id.'/',
            $description === '' || $description === $title ? null : $description,
            Client::isCoverUrl($image) ? $image : null,
            self::line($location['name'] ?? null),
            self::line($location['address'] ?? null),
            self::line($location['cityId'] ?? null),
            self::line($location['city'] ?? null),
            self::coordinate($location['latitude'] ?? null, 41.2, 44.3),
            self::coordinate($location['longitude'] ?? null, 22.3, 28.7),
            ($event['isCanceled'] ?? false) === true,
            $online,
        );
    }

    /**
     * Facebook gives the end only in words: „Jan 22 at 7:00 AM – Jan 31 at 11:00 PM EET“ or „… at 7:00 PM – 8:30 PM EET“.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $schedule
     */
    private static function endsAt(Carbon $startsAt, array $event, array $schedule): Carbon
    {
        $end = self::moment($schedule['endAt'] ?? null);
        $sentence = self::text($schedule['dayTimeSentence'] ?? $event['dayTimeSentence'] ?? $schedule['timeText'] ?? '');

        if ($end === null || ! $end->greaterThan($startsAt)) {
            $end = self::endFromSentence($sentence, $startsAt);
        }

        if ($end === null || ! $end->greaterThan($startsAt)) {
            $end = self::endFromTitle(self::text($event['name'] ?? ''), $startsAt);
        }

        if ($end === null || ! $end->greaterThan($startsAt)) {
            $end = self::endFromDuration(self::text($schedule['duration'] ?? ''), $startsAt);
        }

        return ShowLength::shortenPlaceholder($startsAt, $end ?? $startsAt->copy()->addHours(3));
    }

    public static function endFromSentence(string $sentence, Carbon $startsAt): ?Carbon
    {
        $sentence = trim((string) preg_replace('/[\x{00A0}\x{202F}\x{2009}\s]+/u', ' ', $sentence));
        $parts = preg_split('/\s+[–—-]\s+/u', $sentence) ?: [];

        // The hours are those of the event's own zone. In another zone the length in words is safer.
        if (count($parts) !== 2 || preg_match('/^(.*?)\s*\b(EET|EEST)$/', $parts[1], $match) !== 1) {
            return null;
        }

        if (preg_match('/^(?:(?<day>[A-Z][a-z]{2,8} \d{1,2})(?:, (?<year>\d{4}))?(?: at )?)?(?<hour>\d{1,2}:\d{2} [AP]M)?$/', preg_replace('/^[A-Z][a-z]+day, /', '', $match[1]), $found) !== 1) {
            return null;
        }

        $start = $startsAt->copy()->timezone(self::ZONE);
        $hour = $found['hour'] ?? '';
        $day = $found['day'] ?? '';

        if ($hour === '' && $day === '') {
            return null;
        }

        try {
            if ($day === '') {
                $end = Carbon::parse($start->toDateString().' '.$hour, self::ZONE);

                return ($end->lessThanOrEqualTo($start) ? $end->addDay() : $end)->utc();
            }

            $year = ($found['year'] ?? '') !== '' ? $found['year'] : (string) $start->year;
            $end = Carbon::parse($day.' '.$year.' '.($hour !== '' ? $hour : '23:59'), self::ZONE);

            return ($end->lessThan($start) && ($found['year'] ?? '') === '' ? $end->addYear() : $end)->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * „МЕНАР филм фест | 15-30 януари“ says more than an organiser who gave no end.
     */
    public static function endFromTitle(string $title, Carbon $startsAt): ?Carbon
    {
        $start = $startsAt->copy()->timezone(self::ZONE);
        $month = $start->copy()->locale('bg')->translatedFormat('F');

        if (preg_match('/(?<![\d.])'.$start->day.'\s*[–—-]\s*(\d{1,2})\s+'.$month.'/ui', $title, $match) !== 1
            || (int) $match[1] <= $start->day || (int) $match[1] > $start->daysInMonth) {
            return null;
        }

        return $start->setDay((int) $match[1])->setTime(23, 59)->utc();
    }

    /**
     * „1 hr 30 min“ is a length. „10 days“ is a count of dates: the last of them is nine days after the first.
     */
    public static function endFromDuration(string $value, Carbon $startsAt): ?Carbon
    {
        if (preg_match('/(\d+)\s*(day|week)/i', $value, $match) === 1) {
            $days = max(1, (int) $match[1]) * (strtolower($match[2]) === 'week' ? 7 : 1);

            return $startsAt->copy()->timezone(self::ZONE)->addDays($days - 1)->setTime(23, 59)->utc();
        }

        $minutes = 0;

        if (preg_match('/(\d+)\s*(?:hr|hour)/i', $value, $match) === 1) {
            $minutes += (int) $match[1] * 60;
        }

        if (preg_match('/(\d+)\s*min/i', $value, $match) === 1) {
            $minutes += (int) $match[1];
        }

        return $minutes > 0 ? $startsAt->copy()->addMinutes($minutes) : null;
    }

    private static function moment(mixed $value): ?Carbon
    {
        try {
            $moment = match (true) {
                is_int($value), is_string($value) && preg_match('/^\d{9,11}$/', $value) === 1 => Carbon::createFromTimestampUTC((int) $value),
                is_string($value) && trim($value) !== '' => Carbon::parse($value)->utc(),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }

        return $moment !== null && $moment->year > 2000 ? $moment : null;
    }

    private static function coordinate(mixed $value, float $min, float $max): ?float
    {
        return is_numeric($value) && (float) $value >= $min && (float) $value <= $max ? (float) $value : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function line(mixed $value): ?string
    {
        $line = is_scalar($value) ? self::oneLine(self::plain((string) $value)) : '';

        return $line === '' ? null : $line;
    }

    /** „📍 Стара Загора | 𝟐𝟑.𝟎𝟐.𝟐𝟎𝟐𝟕 ➢ …“ has digits that no phone reads aloud and no search finds. */
    private static function title(string $value): string
    {
        $value = self::oneLine(self::withoutPhones(self::plain($value)));

        return trim((string) preg_replace('/^[\p{So}\p{Cn}\x{FE0F}\x{200D}\s|•·–—-]+|[\p{So}\p{Cn}\x{FE0F}\x{200D}\s|•·–—-]+$/u', '', $value)) ?: $value;
    }

    /** At most 80 letters, and no word cut in two. */
    private static function short(string $title): string
    {
        if (mb_strlen($title) <= 80) {
            return $title;
        }

        return trim((string) preg_replace('/[\s\p{P}|]+\S*$/u', '', mb_substr($title, 0, 80))).'…';
    }

    private static function description(string $value): string
    {
        $value = self::withoutPhones(self::plain($value));
        $value = (string) preg_replace('/[^\S\n]+/u', ' ', $value);
        $value = (string) preg_replace('/ ?\n ?/u', "\n", $value);

        return trim((string) preg_replace('/\n{3,}/u', "\n\n", $value));
    }

    private static function plain(string $value): string
    {
        $value = html_entity_decode(strip_tags(str_replace(["\r\n", "\r"], "\n", $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Bold and script letters from the maths block are ordinary letters in costume.
        return (string) preg_replace_callback(
            '/[\x{1D400}-\x{1D7FF}]+/u',
            fn (array $match): string => \Normalizer::normalize($match[0], \Normalizer::FORM_KC) ?: $match[0],
            $value,
        );
    }

    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /** A number of a person is taken out. A date or a list of hours stays. */
    private static function withoutPhones(string $value): string
    {
        return (string) preg_replace_callback(
            '/(?:(?<![\p{L}\p{N}])(?:тел|телефон|phone|tel)\.?[^\S\n]*[:.]?[^\S\n]*)?(?<![\d.])(?<number>(?:\+|00|0|359)[\d \x{00A0}().\/-]{6,}\d)/ui',
            function (array $match): string {
                $digits = strlen((string) preg_replace('/\D/', '', $match['number']));

                return $digits < 9 || $digits > 14 || preg_match('/(?<!\d)\d{1,2}[.\/-]\d{1,2}[.\/-](?:20)?\d{2}(?!\d)/', $match['number']) === 1
                    ? $match[0]
                    : '';
            },
            $value,
        );
    }
}
