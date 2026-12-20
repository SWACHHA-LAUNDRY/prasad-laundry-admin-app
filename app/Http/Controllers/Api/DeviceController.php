<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Models\RiderLocation;
use App\Models\RiderShift;
use App\Models\User;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public function registerToken(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string|max:512',
            'platform' => 'nullable|in:android,ios,web',
            'app' => 'nullable|in:rider,client,admin',
        ]);

        $row = DeviceToken::query()->updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'token' => $data['token'],
            ],
            [
                'platform' => $data['platform'] ?? 'android',
                'app' => $data['app'] ?? 'rider',
                'last_used_at' => now(),
            ]
        );

        return response()->json(['message' => 'Device registered', 'id' => $row->id]);
    }

    public function unregisterToken(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string|max:512',
        ]);

        DeviceToken::query()
            ->where('user_id', $request->user()->id)
            ->where('token', $data['token'])
            ->delete();

        return response()->json(['message' => 'Device removed']);
    }

    public function pingLocation(Request $request)
    {
        abort_unless($request->user()->role === 'rider' || $request->user()->isAdmin(), 403);
        if ($request->user()->role === 'rider') {
            $open = RiderShift::query()
                ->where('rider_id', $request->user()->id)
                ->whereNull('ended_at')
                ->exists();
            abort_unless($open, 422, 'Location sharing runs only while the ride is open.');
        }

        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0|max:5000',
            'order_id' => 'nullable|exists:orders,id',
            'recorded_at' => 'nullable|date',
        ]);

        $riderId = $request->user()->role === 'rider'
            ? $request->user()->id
            : $request->integer('rider_id', $request->user()->id);

        if (isset($data['accuracy']) && (float) $data['accuracy'] > 1000) {
            return response()->json([
                'message' => 'Ignored coarse location',
                'ignored' => true,
            ]);
        }

        $row = RiderLocation::query()->create([
            'rider_id' => $riderId,
            'lat' => $data['lat'],
            'lng' => $data['lng'],
            'accuracy' => $data['accuracy'] ?? null,
            'order_id' => $data['order_id'] ?? null,
            'recorded_at' => $data['recorded_at'] ?? now(),
        ]);

        return response()->json([
            'message' => 'Location saved',
            'id' => $row->id,
            'recorded_at' => $row->recorded_at?->toIso8601String(),
        ], 201);
    }

    public function latestLocations(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $riderIds = User::query()->where('role', 'rider')->where('is_active', true)->pluck('id');

        $rows = [];
        foreach ($riderIds as $riderId) {
            $loc = RiderLocation::query()
                ->where('rider_id', $riderId)
                ->with('rider:id,name,phone')
                ->latest('recorded_at')
                ->first();
            if (! $loc) {
                continue;
            }
            $rows[] = [
                'rider_id' => $loc->rider_id,
                'rider_name' => $loc->rider?->name,
                'phone' => $loc->rider?->phone,
                'lat' => $loc->lat,
                'lng' => $loc->lng,
                'accuracy' => $loc->accuracy,
                'order_id' => $loc->order_id,
                'recorded_at' => $loc->recorded_at?->toIso8601String(),
            ];
        }

        return response()->json(['data' => $rows]);
    }
}
