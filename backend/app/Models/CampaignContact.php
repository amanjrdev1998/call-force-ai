<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignContact extends Model
{
    protected $fillable = [
        'campaign_id', 'phone', 'name', 'context', 'custom_fields',
        'status', 'attempts', 'duration_seconds',
    ];

    protected function casts(): array
    {
        return ['context' => 'array', 'custom_fields' => 'array'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
