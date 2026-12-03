<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'status',
        'has_sms', 'has_call_transfer', 'has_caller_memory', 'wallet_balance',
    ];

    protected function casts(): array
    {
        return [
            'has_sms' => 'boolean',
            'has_call_transfer' => 'boolean',
            'has_caller_memory' => 'boolean',
            'wallet_balance' => 'decimal:2',
        ];
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }

    public function callTransactions(): HasMany
    {
        return $this->hasMany(CallTransaction::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
