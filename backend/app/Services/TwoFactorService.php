<?php

namespace App\Services;

use App\Models\User;

/**
 * Minimal TOTP (RFC 6238) — no extra package needed.
 * Secret is stored encrypted (User cast). Code = 6 digits, 30s window,
 * ±1 window tolerance. Enable via POST /api/auth/2fa/enable which returns
 * the secret (show once, store in an authenticator app); verify with
 * POST /api/auth/2fa/verify {code}.
 */
class TwoFactorService
{
    /** Proper RFC 4648 base32 secret: 20 random bytes -> 32 chars, A-Z2-7. */
    public function generateSecret(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $b) {
            $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }
        $secret = '';
        foreach (str_split($bits, 5) as $chunk) {
            $secret .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
        }

        return $secret; // 32 chars
    }

    public function verify(User $user, string $code): bool
    {
        $secret = $user->two_factor_secret;
        if (! $secret) {
            return false;
        }
        $time = (int) floor(time() / 30);
        for ($i = -1; $i <= 1; $i++) {
            if (hash_equals($this->codeFor($secret, $time + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    public function codeFor(string $secret, int $time): string
    {
        $key = $this->base32Decode($secret);
        $msg = pack('N*', 0) . pack('N*', $time);
        $hash = hash_hmac('sha1', $msg, $key, true);
        $offset = ord($hash[19]) & 0xf;
        $code = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($code % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $b32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $b32 = strtoupper(rtrim($b32, '='));
        $bits = '';
        foreach (str_split($b32) as $c) {
            $bits .= str_pad(decbin(strpos($alphabet, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
