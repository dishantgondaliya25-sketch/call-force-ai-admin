<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignContact extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_id',
        'organization_id',
        'phone_number',
        'name',
        'context',
        'custom_columns',
        'status',
        'attempt_count',
        'call_duration',
        'last_attempt_at',
        'final_status',
        'error_details',
    ];

    protected function casts(): array
    {
        return [
            'custom_columns' => 'array',
            'attempt_count' => 'integer',
            'call_duration' => 'integer',
            'last_attempt_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
