<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrashReport;
use App\Models\Device;
use App\Services\Discord\ReportChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

class CrashController extends Controller
{
    public function store(Request $request, ReportChannel $discord): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:500'],
            'stack' => ['nullable', 'string', 'max:8000'],
            'platform' => ['nullable', 'string', 'max:40'],
            'fatal' => ['nullable', 'boolean'],
        ]);

        $id = $request->header('X-Device-Id');
        $hash = is_string($id) && Str::isUuid($id) ? hash('sha256', $id) : null;
        if ($hash !== null) {
            Device::record($hash);
        }

        $crash = CrashReport::query()->create([
            'device_hash' => $hash,
            'platform' => $data['platform'] ?? null,
            'message' => trim($data['message']),
            'stack' => $data['stack'] ?? null,
            'fatal' => (bool) ($data['fatal'] ?? false),
        ]);

        defer(fn () => $discord->crash($crash->message));

        return response()->json(['stored' => true], 201);
    }
}
