<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use App\Support\LatinBulgarian;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
}
