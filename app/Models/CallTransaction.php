<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'agent_id',
        'campaign_id',
        'campaign_contact_id',
        'call_id',
        'direction',
        'from_number',
        'to_number',
        'call_duration',
        'cost',
        'revenue',
        'profit',
        'status',
        'transaction_date',
    ];

    protected function casts(): array
    {
        return [
            'call_duration' => 'integer',
            'cost' => 'decimal:4',
            'revenue' => 'decimal:4',
            'profit' => 'decimal:4',
            'transaction_date' => 'datetime',
        ];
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

    public function campaignContact(): BelongsTo
    {
        return $this->belongsTo(CampaignContact::class);
    }
}
