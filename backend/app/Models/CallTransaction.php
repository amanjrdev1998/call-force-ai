<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id', 'agent_id', 'campaign_id', 'duration_seconds',
        'cost', 'revenue', 'profit', 'status', 'called_at',
    ];

    protected function casts(): array
    {
        return [
            'cost' => 'decimal:2',
            'revenue' => 'decimal:2',
            'profit' => 'decimal:2',
            'called_at' => 'datetime',
        ];
    }

    /** Keep profit consistent: profit = revenue - cost. */
    protected static function booted(): void
    {
        static::saving(function (CallTransaction $tx) {
            $tx->profit = round((float) $tx->revenue - (float) $tx->cost, 2);
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
