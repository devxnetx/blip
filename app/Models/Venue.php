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

    public function categoryLabel(): string
    {
        $names = [];

        foreach ($this->categories ?? [] as $category) {
            if (is_array($category) && is_string($category['name'] ?? null) && $category['name'] !== '') {
                $names[] = $category['name'];
            }
        }

        return implode(', ', $names);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function hourLines(): array
    {
        $days = [
            'MO' => 'Понеделник',
            'TU' => 'Вторник',
            'WE' => 'Сряда',
            'TH' => 'Четвъртък',
            'FR' => 'Петък',
            'SA' => 'Събота',
            'SU' => 'Неделя',
        ];
        $lines = [];

        foreach ($this->hours ?? [] as $day) {
            if (! is_array($day)) {
                continue;
            }

            $label = $days[$day['dow'] ?? ''] ?? (string) ($day['dow'] ?? '');
            $slots = [];

            foreach ($day['slots'] ?? [] as $slot) {
                if (! is_array($slot)) {
                    continue;
                }

                $start = substr((string) ($slot['start_time'] ?? ''), 0, 5);
                $end = substr((string) ($slot['end_time'] ?? ''), 0, 5);
                if ($start !== '' && $end !== '') {
                    $slots[] = $start.'–'.$end;
                }
            }

            $lines[] = [$label, $slots === [] ? 'Затворено' : implode(', ', $slots)];
        }

        return $lines;
    }

    /**
     * @return array{id: int, name: string, latitude: float, longitude: float, category: string}
     */
    public function toMapPoint(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'category' => $this->categoryLabel(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toMapDetail(): array
    {
        return [
            ...$this->toMapPoint(),
            'city' => $this->city,
            'district' => $this->district,
            'address' => $this->address,
            'phone' => $this->phone,
            'rating' => $this->rating,
            'reviews' => $this->reviews_count,
            'price_level' => $this->price_level,
            'description' => $this->description,
            'photo' => $this->photoUrl(),
            'hours' => $this->hourLines(),
            'website' => $this->website,
            'instagram' => $this->instagram,
            'facebook' => $this->facebook,
            'url' => $this->url,
        ];
    }

    public function photoUrl(): ?string
    {
        foreach ($this->photos ?? [] as $photo) {
            if (is_string($photo) && str_starts_with($photo, 'https://')) {
                return $photo;
            }
        }

        return null;
    }
}
