<?php

namespace App\Http\Controllers;

use App\Services\TwoFactorService;
use Illuminate\Http\Request;

class TwoFactorController extends Controller
{
    /** POST /api/auth/2fa/enable — generates a secret, returns it ONCE. */
    public function enable(Request $request, TwoFactorService $tfa)
    {
        $user = $request->user();
        $secret = $tfa->generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_enabled' => false])->save();

        return response()->json([
            'secret' => $secret,
            'otpauth_url' => 'otpauth://totp/CallForceAI:' . urlencode($user->email)
                . '?secret=' . $secret . '&issuer=CallForceAI',
            'message' => 'Add this secret to your authenticator app, then verify a code.',
        ]);
    }

    /** POST /api/auth/2fa/verify {code} — enables 2FA after a valid code. */
    public function verify(Request $request, TwoFactorService $tfa)
    {
        $data = $request->validate(['code' => 'required|string|size:6']);
        $user = $request->user();
        if (! $tfa->verify($user, $data['code'])) {
            return response()->json(['message' => 'Invalid code'], 422);
        }
        $user->forceFill(['two_factor_enabled' => true])->save();

        return response()->json(['message' => 'Two-factor authentication enabled']);
    }

    /** POST /api/auth/2fa/disable */
    public function disable(Request $request)
    {
        $user = $request->user();
        $user->forceFill(['two_factor_secret' => null, 'two_factor_enabled' => false])->save();

        return response()->json(['message' => 'Two-factor authentication disabled']);
    }
}
