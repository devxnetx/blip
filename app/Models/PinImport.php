<?php

namespace App\Models;

use App\Services\Discord\ReportChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['source', 'started_at', 'finished_at', 'duration_seconds', 'pins_count', 'unassigned_count', 'successful', 'error'])]
class PinImport extends Model
{
    public const SOURCE_SPORTEN = 'sportenkalendar';

    public const SOURCE_EVENTIBG = 'eventibg';

    public const SOURCE_KUPIBILETI = 'kupibileti';

    public const SOURCE_AKTUALNITENOVINI = 'aktualnitenovini';

    public const SOURCE_FACEBOOK = 'facebook';

    public const SOURCE_BILET = 'bilet';

    public const LABELS = [
        self::SOURCE_SPORTEN => 'Спортен календар',
        self::SOURCE_EVENTIBG => 'EventiBG',
        self::SOURCE_KUPIBILETI => 'Купи билети',
        self::SOURCE_AKTUALNITENOVINI => 'Актуалните новини',
        self::SOURCE_FACEBOOK => 'Facebook събития',
        self::SOURCE_BILET => 'Билет',
    ];

    public static function facebookWideIsDue(): bool
    {
        $last = self::query()
            ->where('source', self::SOURCE_FACEBOOK)
            ->where('successful', true)
            ->latest('id')
            ->first();

        if ($last?->started_at === null) {
            return true;
        }

        return $last->started_at->lte(now()->subDays(14));
    }

    public static function begin(string $source): self
    {
        return self::query()->create([
            'source' => $source,
            'started_at' => now(),
            'successful' => false,
        ]);
    }

    public function sourceLabel(): string
    {
        return self::LABELS[$this->source] ?? $this->source;
    }

    public function durationLabel(): string
    {
        if ($this->finished_at === null) {
            return '—';
        }

        $seconds = (int) $this->duration_seconds;

        if ($seconds < 1) {
            return 'под 1 сек';
        }

        if ($seconds < 60) {
            return $seconds.' сек';
        }

        $minutes = intdiv($seconds, 60);
        $rest = $seconds % 60;

        return $rest === 0 ? $minutes.' мин' : $minutes.' мин '.$rest.' сек';
    }

    /**
     * @param  array{upcoming?: int, current?: int, unassigned?: int}  $counts
     */
    public function complete(array $counts): void
    {
        $this->close($counts, true, null);
    }

    /**
     * @param  array{upcoming?: int, current?: int, unassigned?: int}  $counts
     */
    public function fail(array $counts, string $error): void
    {
        $this->close($counts, false, mb_substr($error, 0, 500));

        // One message when it breaks, then one a week. A source failed for two weeks once and nobody saw it.
        $good = self::lastGood($this->source);
        $streak = self::query()
            ->where('source', $this->source)
            ->where('id', '<=', $this->id)
            ->when($good !== null, fn ($query) => $query->where('id', '>', $good->id))
            ->count();

        if ($streak % 7 === 1) {
            app(ReportChannel::class)->importFailed(
                $this->sourceLabel(),
                $error,
                $good?->started_at?->timezone('Europe/Sofia')->format('d.m.Y'),
            );
        }
    }

    public static function lastGood(string $source): ?self
    {
        return self::query()->where('source', $source)->where('successful', true)->latest('id')->first();
    }

    /**
     * How each source is doing now, for the top of the admin page.
     *
     * @return list<array{label: string, last: self, good: ?self, failing: bool}>
     */
    public static function health(): array
    {
        $rows = [];

        foreach (self::LABELS as $source => $label) {
            $last = self::query()->where('source', $source)->whereNotNull('finished_at')->latest('id')->first();

            if ($last === null) {
                continue;
            }

            $rows[] = [
                'label' => $label,
                'last' => $last,
                'good' => $last->successful ? $last : self::lastGood($source),
                'failing' => ! $last->successful,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['failing'] <=> $a['failing']);

        return $rows;
    }

    /**
     * @param  array{upcoming?: int, current?: int, unassigned?: int}  $counts
     */
    private function close(array $counts, bool $successful, ?string $error): void
    {
        $finished = now();

        $this->forceFill([
            'finished_at' => $finished,
            'duration_seconds' => (int) round(abs($this->started_at->diffInSeconds($finished))),
            'pins_count' => (int) (($counts['upcoming'] ?? 0) + ($counts['current'] ?? 0) + ($counts['unassigned'] ?? 0)),
            'unassigned_count' => (int) ($counts['unassigned'] ?? 0),
            'successful' => $successful,
            'error' => $error,
        ])->save();
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_seconds' => 'integer',
            'pins_count' => 'integer',
            'unassigned_count' => 'integer',
            'successful' => 'boolean',
        ];
    }
}
