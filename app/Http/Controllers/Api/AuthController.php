<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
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
            'remember' => 'nullable|boolean',
        ]);

        $user = User::query()->where('email', $data['email'])->first();
        if (!$user || !Hash::check($data['password'], $user->password) || !$user->is_active) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        $remember = $request->boolean('remember', true);
        // Unchecked: 24 hours. Remember me: 2 years on this device (survives browser close).
        $expiresAt = $remember ? now()->addYears(2) : now()->addDay();
        $token = $user->createToken($user->role, ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->load('clientProfile'),
            'remember' => $remember,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->load('clientProfile.addresses'));
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($user->id)],
            'company_name' => 'nullable|string|max:120',
        ]);

        $email = strtolower(trim($data['email']));
        $previous = $user->email;

        DB::transaction(function () use ($user, $data, $email, $previous) {
            $user->name = trim($data['name']);
            $user->email = $email;
            if ($previous !== $email) {
                $user->email_verified_at = null;
            }
            $user->save();

            if ($previous !== $email) {
                DB::table('password_reset_tokens')->where('email', $previous)->delete();
            }

            if ($user->role === 'client' && $user->clientProfile && array_key_exists('company_name', $data)) {
                $user->clientProfile->company_name = trim((string) ($data['company_name'] ?? '')) ?: null;
                $user->clientProfile->save();
            }
        });

        return response()->json([
            'user' => $user->fresh()->load('clientProfile.addresses'),
            'message' => 'Profile updated.',
        ]);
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

    public function forgotPassword(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
        ]);

        $email = strtolower(trim($data['email']));
        $user = User::query()->where('email', $email)->where('is_active', true)->first();

        // Always return the same message to avoid email enumeration.
        $response = [
            'message' => 'If that email is registered, a reset code has been sent.',
        ];

        if (!$user) {
            return response()->json($response);
        }

        $code = (string) random_int(100000, 999999);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            ['token' => Hash::make($code), 'created_at' => now()]
        );

        try {
            Mail::raw(
                "Your SWACHHA Laundry password reset code is: {$code}\n\nThis code expires in 30 minutes.\nIf you did not request this, you can ignore this email.",
                function ($message) use ($email) {
                    $message->to($email)->subject('SWACHHA Laundry — password reset code');
                }
            );
        } catch (\Throwable $e) {
            Log::warning('Password reset mail failed', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }

        Log::info('Password reset code generated', ['email' => $email]);

        if (app()->environment('local')) {
            $response['dev_code'] = $code;
        }

        return response()->json($response);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'code' => 'required|string|size:6',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $email = strtolower(trim($data['email']));
        $row = DB::table('password_reset_tokens')->where('email', $email)->first();

        $createdAt = $row?->created_at ? \Carbon\Carbon::parse($row->created_at) : null;
        if (
            !$row ||
            !$createdAt ||
            $createdAt->lt(now()->subMinutes(30)) ||
            !Hash::check($data['code'], $row->token)
        ) {
            throw ValidationException::withMessages([
                'code' => ['Invalid or expired reset code.'],
            ]);
        }

        $user = User::query()->where('email', $email)->where('is_active', true)->first();
        if (!$user) {
            throw ValidationException::withMessages([
                'email' => ['Account not found.'],
            ]);
        }

        $user->update(['password' => $data['password']]);
        $user->tokens()->delete();
        DB::table('password_reset_tokens')->where('email', $email)->delete();

        return response()->json(['message' => 'Password updated. You can sign in now.']);
    }
}
