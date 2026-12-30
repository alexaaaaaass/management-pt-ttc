<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login user dan kembalikan Sanctum Bearer Token beserta Role & Permission Spatie.
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email'       => ['required', 'email'],
            'password'    => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        /** @var User|null $user */
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password yang Anda masukkan tidak valid.'],
            ]);
        }

        if (! $user->canAccessErp()) {
            $user->tokens()->delete();

            return response()->json([
                'message' => 'Akun Anda tidak aktif atau sudah resign. Hubungi HRD atau Administrator.',
            ], 403);
        }

        // Bersihkan token kedaluwarsa milik user ini
        $user->tokens()->where('expires_at', '<', now())->delete();

        $deviceName = $credentials['device_name'] ?? 'ttc-nextjs-web';
        $expirationMinutes = max(1, (int) config('sanctum.expiration', 480));
        $expiresAt = now()->addMinutes($expirationMinutes);
        $token = $user->createToken($deviceName, ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'message'     => 'Login berhasil.',
            'token'       => $token,
            'token_type'  => 'Bearer',
            'expires_at'  => $expiresAt->toIso8601String(),
            'user'        => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
            ],
            'roles'       => $user->getRoleNames()->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
        ]);
    }

    /**
     * Ambil informasi user yang sedang login beserta daftar Role & Permission.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user'        => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
            ],
            'roles'       => $user->getRoleNames()->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
        ]);
    }

    /**
     * Logout & cabut token Sanctum saat ini (atau seluruh perangkat jika all_devices=true).
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user && $request->boolean('all_devices')) {
            $user->tokens()->delete();
        } else {
            $token = $user?->currentAccessToken();
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }
        }

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }
}

