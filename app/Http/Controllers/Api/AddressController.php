<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClientAddress;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function index(Request $request)
    {
        $client = $request->user()->clientProfile;
        abort_unless($client, 403);

        return response()->json($client->addresses()->latest()->get());
    }

    public function store(Request $request)
    {
        $client = $request->user()->clientProfile;
        abort_unless($client, 403);

        $data = $request->validate([
            'label' => 'nullable|string|max:60',
            'address_line' => 'required|string|max:255',
            'city' => 'nullable|string|max:80',
            'pin_code' => 'nullable|string|max:12',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'is_default' => 'nullable|boolean',
        ]);

        if (!empty($data['is_default'])) {
            $client->addresses()->update(['is_default' => false]);
        }

        $address = $client->addresses()->create($data);

        return response()->json($address, 201);
    }

    public function locate(Request $request)
    {
        abort_unless($request->user()->clientProfile, 403);

        $data = $request->validate([
            'address_line' => 'required|string|max:255',
            'city' => 'nullable|string|max:80',
            'pin_code' => 'nullable|string|max:12',
        ]);

        $point = app(\App\Services\ApproximateLocation::class)->lookup(
            $data['address_line'],
            $data['city'] ?? null,
            $data['pin_code'] ?? null,
        );

        return response()->json(['data' => $point]);
    }

    public function update(Request $request, ClientAddress $address)
    {
        $client = $request->user()->clientProfile;
        abort_unless($client && (int) $address->client_id === (int) $client->id, 403);

        $data = $request->validate([
            'label' => 'nullable|string|max:60',
            'address_line' => 'required|string|max:255',
            'city' => 'nullable|string|max:80',
            'pin_code' => 'nullable|string|max:12',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'is_default' => 'nullable|boolean',
        ]);

        $moved = trim((string) $address->address_line) !== trim($data['address_line'])
            || trim((string) $address->city) !== trim((string) ($data['city'] ?? ''))
            || trim((string) $address->pin_code) !== trim((string) ($data['pin_code'] ?? ''));

        $latitude = $data['latitude'] ?? null;
        $longitude = $data['longitude'] ?? null;
        if (($latitude === null || $longitude === null) && ($moved || $address->latitude === null || $address->longitude === null)) {
            $point = app(\App\Services\ApproximateLocation::class)->lookup(
                $data['address_line'],
                $data['city'] ?? null,
                $data['pin_code'] ?? null,
            );
            $latitude = $point['latitude'] ?? null;
            $longitude = $point['longitude'] ?? null;
        } elseif ($latitude === null || $longitude === null) {
            $latitude = $address->latitude;
            $longitude = $address->longitude;
        }

        $makeDefault = ! empty($data['is_default']);
        if ($makeDefault) {
            $client->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
        }

        $address->fill([
            'label' => trim((string) ($data['label'] ?? '')) ?: null,
            'address_line' => trim($data['address_line']),
            'city' => trim((string) ($data['city'] ?? '')) ?: null,
            'pin_code' => trim((string) ($data['pin_code'] ?? '')) ?: null,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'is_default' => $makeDefault ? true : $address->is_default,
        ]);
        $address->save();

        return response()->json($address->fresh());
    }
}
