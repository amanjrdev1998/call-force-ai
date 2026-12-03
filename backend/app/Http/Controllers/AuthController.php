<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /** POST /api/auth/login — Sanctum token login. */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        // Simple 2FA gate: if enabled, a valid 6-digit code is required.
        // The code is a TOTP-style code derived from the stored secret; for
        // the demo seed, 2FA is disabled on all accounts.
        if ($user->two_factor_enabled) {
            $code = $request->input('two_factor_code');
            if (! $code || ! app(\App\Services\TwoFactorService::class)->verify($user, $code)) {
                return response()->json(['message' => 'Two-factor code required or invalid', 'two_factor_required' => true], 422);
            }
        }

        $token = $user->createToken('admin-panel')->plainTextToken;
        AuditLog::record($user, 'auth.login');

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles()->pluck('name'),
                'permissions' => $user->permissionNames(),
            ],
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'roles' => $user->roles()->pluck('name'),
            'permissions' => $user->permissionNames(),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out']);
    }
}
