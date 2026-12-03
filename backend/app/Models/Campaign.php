<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    public const MAX_CONTACTS = 5000;

    protected $fillable = [
        'organization_id', 'agent_id', 'name', 'outbound_number',
        'status', 'concurrency_limit', 'total_contacts', 'processed_contacts',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CampaignContact::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['active', 'paused'], true);
    }

    /** Counts per contact status — one GROUP BY query, not N queries. */
    public function progress(): array
    {
        $counts = $this->contacts()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status')
            ->all();
        $all = ['pending' => 0, 'dialing' => 0, 'in_progress' => 0, 'ended' => 0,
            'declined' => 0, 'unanswered' => 0, 'failed' => 0, 'cancelled' => 0];
        foreach ($counts as $status => $c) {
            $all[$status] = (int) $c;
        }
        $all['total'] = $this->total_contacts;
        $all['processed'] = array_sum(array_intersect_key($all, array_flip(
            ['ended', 'declined', 'unanswered', 'failed', 'cancelled']
        )));

        return $all;
    }
}
