<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pin_id', 'device_hash', 'reason'])]
class Report extends Model
{
    public const DELETES_AT = 5;

    /** @var array<string, string> */
    public const PHRASES = [
        'duplicate' => 'duplicate',
        'offensive' => 'offensive',
        'abusive' => 'abusive',
        'wrong_location' => 'wrong location',
        'wrong_info' => 'wrong info',
    ];

    /** @var array<string, string> */
    public const LABELS = [
        'duplicate' => 'Дубликат',
        'offensive' => 'Обидно',
        'abusive' => 'Злоупотреба',
        'wrong_location' => 'Грешно място',
        'wrong_info' => 'Грешна информация',
    ];

    public function pin(): BelongsTo
    {
        return $this->belongsTo(Pin::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->reason] ?? 'Доклад';
    }
}
