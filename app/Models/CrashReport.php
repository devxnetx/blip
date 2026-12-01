<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['device_hash', 'platform', 'message', 'stack', 'fatal'])]
class CrashReport extends Model
{
    protected function casts(): array
    {
        return [
            'fatal' => 'boolean',
        ];
    }
}
