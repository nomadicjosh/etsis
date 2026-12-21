<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;

/** Reads both providers' sign-in settings summaries; the read is audited. */
final readonly class InstitutionalSsoSettingsQuery implements Query
{
}
