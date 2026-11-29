<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'oink_id',
    'name',
    'slug',
    'url',
    'description',
    'rating',
    'reviews_count',
    'categories',
    'city',
    'district',
    'address',
    'postal_code',
    'latitude',
    'longitude',
    'hours',
    'photos',
    'price_level',
    'features',
    'email',
    'website',
    'facebook',
    'instagram',
    'phone',
    'phone_type',
    'phone_visible',
    'claimed',
    'operational_status',
    'ranking',
    'ratings',
])]
class Venue extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'decimal:2',
            'reviews_count' => 'integer',
            'categories' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'hours' => 'array',
            'photos' => 'array',
            'features' => 'array',
            'phone_visible' => 'boolean',
            'claimed' => 'boolean',
            'operational_status' => 'array',
            'ranking' => 'array',
            'ratings' => 'array',
        ];
    }
}
