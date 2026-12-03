<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GatewaySetting extends Model
{
    protected $fillable = ['provider', 'secret_key', 'publishable_key', 'webhook_secret', 'test_mode'];

    protected $hidden = ['secret_key', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            // Encrypted at rest; Laravel decrypts on read.
            'secret_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'test_mode' => 'boolean',
        ];
    }

    /** Safe for API responses: never the full key, only the last 4 chars. */
    public function masked(): array
    {
        $mask = function (?string $v): ?string {
            if (! $v) {
                return null;
            }
            return '...' . substr($v, -4);
        };

        return [
            'provider' => $this->provider,
            'publishable_key' => $mask($this->publishable_key),
            'secret_key' => $mask($this->secret_key),
            'webhook_secret' => $mask($this->webhook_secret),
            'test_mode' => $this->test_mode,
        ];
    }
}
