<?php

declare(strict_types=1);

namespace Domain\Communications\Enum;

enum CampaignChannel: string
{
    case Email = 'email';
    case Sms = 'sms';
}
