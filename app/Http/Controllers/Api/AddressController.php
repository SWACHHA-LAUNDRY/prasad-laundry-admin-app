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
}
