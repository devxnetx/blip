<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['blocker_hash', 'blocked_hash'])]
class DeviceBlock extends Model
{
}
