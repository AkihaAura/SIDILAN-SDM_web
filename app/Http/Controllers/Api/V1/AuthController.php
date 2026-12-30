<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required_without_all:email,nip', 'nullable', 'string'],
            'email' => ['required_without_all:login,nip', 'nullable', 'string'],
            'nip' => ['required_without_all:login,email', 'nullable', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $identifier = trim((string) ($validated['login'] ?? $validated['email'] ?? $validated['nip'] ?? ''));

        $user = User::query()
            ->where('email', $identifier)
            ->orWhere('nip', $identifier)
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Email/NIP atau password tidak sesuai.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'message' => 'Akun Anda sedang nonaktif. Hubungi Super Admin.',
            ], 403);
        }

        if (!$user->isPegawai()) {
            return response()->json([
                'message' => 'API mobile ini hanya untuk akun Pegawai/ASN.',
            ], 403);
        }

        $deviceName = $validated['device_name'] ?? 'sidilan-mobile';
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatUser($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->formatUser($request->user()),
        ]);
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'nip' => $user->nip,
            'role' => $user->role,
            'is_active' => $user->is_active,
        ];
    }
}
