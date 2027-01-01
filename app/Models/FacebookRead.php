<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['external_id', 'starts_at', 'outcome'])]
class FacebookRead extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'external_id';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['starts_at' => 'datetime'];
    }
}
