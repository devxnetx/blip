<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pin;
use App\Models\Venue;
use App\Services\SportenKalendar\NominatimGeocoder;
use App\Support\LatinBulgarian;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VenueController extends Controller
{
    /**
     * @var array<string, string>
     */
    public const CITIES = [
        'гр. София' => 'София',
        'гр. Пловдив' => 'Пловдив',
        'гр. Варна' => 'Варна',
        'гр. Бургас' => 'Бургас',
        'гр. Стара Загора' => 'Стара Загора',
    ];

    public function index(Request $request): View
    {
        $query = trim($request->string('q')->toString());
        if (mb_strlen($query) > 80) {
            $query = mb_substr($query, 0, 80);
        }

        $city = $request->string('city')->toString();
        if (! array_key_exists($city, self::CITIES)) {
            $city = '';
        }

        $venues = Venue::query()
            ->when($city !== '', fn (Builder $venues) => $venues->where('city', $city))
            ->when($query !== '', function (Builder $venues) use ($query): void {
                $venues->where(function (Builder $match) use ($query): void {
                    foreach (LatinBulgarian::forms($query) as $form) {
                        $like = '%'.addcslashes($form, '%_\\').'%';
                        $match->orWhere('name', 'like', $like)
                            ->orWhere('city', 'like', $like)
                            ->orWhere('district', 'like', $like)
                            ->orWhere('address', 'like', $like);
                    }
                });
            })
            ->orderBy('city')
            ->orderBy('name')
            ->paginate(40)
            ->withQueryString();

        return view('admin.venues.index', [
            'venues' => $venues,
            'query' => $query,
            'city' => $city,
            'cities' => self::CITIES,
            'total' => Venue::query()->count(),
        ]);
    }

    public function show(Venue $venue): View
    {
        return view('admin.venues.show', [
            'venue' => $venue,
        ]);
    }

    public function destroy(Venue $venue): JsonResponse
    {
        $venue->delete();

        return response()->json(['deleted' => true]);
    }

    public function move(Request $request, Venue $venue, NominatimGeocoder $geocoder): JsonResponse
    {
        $data = $request->validate([
            'address' => ['nullable', 'string', 'max:180'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ], [
            'address.max' => 'Адресът може да е до 180 знака.',
            'latitude.required_with' => 'Избери място на картата.',
            'longitude.required_with' => 'Избери място на картата.',
            'latitude.between' => 'Избери място на картата.',
            'longitude.between' => 'Избери място на картата.',
        ]);

        $address = trim((string) ($data['address'] ?? ''));
        $hasPoint = isset($data['latitude'], $data['longitude'])
            && $data['latitude'] !== null
            && $data['longitude'] !== null;

        if ($address === '' && ! $hasPoint) {
            throw ValidationException::withMessages([
                'address' => 'Напиши адрес или избери място на картата.',
            ]);
        }

        if ($hasPoint) {
            $latitude = (float) $data['latitude'];
            $longitude = (float) $data['longitude'];
        } else {
            $city = (new Pin)->forceFill([
                'latitude' => $venue->latitude,
                'longitude' => $venue->longitude,
            ])->addressCity();
            $lookup = $this->addressInCity($city['name'], $address);

            try {
                $point = $geocoder->locate($lookup);
            } catch (\RuntimeException) {
                throw ValidationException::withMessages([
                    'address' => 'Адресът не се намери. Опитай пак след малко.',
                ]);
            }

            if ($point === null || Pin::metersBetween(
                $point['latitude'],
                $point['longitude'],
                $city['latitude'],
                $city['longitude'],
            ) > 30000) {
                throw ValidationException::withMessages([
                    'address' => 'Адресът не се намери.',
                ]);
            }

            $latitude = $point['latitude'];
            $longitude = $point['longitude'];
            $venue->address = $address;
        }

        $venue->latitude = $latitude;
        $venue->longitude = $longitude;
        $venue->save();

        return response()->json($venue->fresh()->toMapDetail());
    }

    private function addressInCity(string $city, string $address): string
    {
        if (mb_stripos($address, $city) !== false) {
            return $address;
        }

        return $city.', '.$address;
    }
}
