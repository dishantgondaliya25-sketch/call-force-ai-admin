<?php

namespace App\Enums;

enum CampaignStatus: string
{
    case DRAFT = 'draft';
    case RUNNING = 'running';
    case PAUSED = 'paused';
    case COMPLETED = 'completed';
    case STOPPED = 'stopped';

    public static function activeStatuses(): array
    {
        return [self::RUNNING->value, self::PAUSED->value];
    }
}
