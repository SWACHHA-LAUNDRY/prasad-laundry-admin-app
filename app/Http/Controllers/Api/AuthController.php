<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string|max:20|unique:users,phone',
            'password' => 'required|string|min:6',
            'client_type' => 'nullable|in:retail,commercial',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => 'client',
        ]);

        Client::create([
            'user_id' => $user->id,
            'client_type' => $data['client_type'] ?? 'retail',
        ]);

        $token = $user->createToken('client')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->load('clientProfile'),
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::query()->where('email', $data['email'])->first();
        if (!$user || !Hash::check($data['password'], $user->password) || !$user->is_active) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        $token = $user->createToken($user->role)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->load('clientProfile'),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->load('clientProfile.addresses'));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function verifyPhone(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string|max:20',
            'otp' => 'required|string',
        ]);

        // Phase-2 ready stub: accept 123456 in local/dev
        if ($data['otp'] !== '123456' && !app()->environment('local')) {
            return response()->json(['message' => 'Invalid OTP'], 422);
        }

        $user = $request->user();
        $user->update([
            'phone' => $data['phone'],
            'phone_verified_at' => now(),
        ]);

        return response()->json(['message' => 'Phone verified', 'user' => $user->fresh()]);
    }
}
