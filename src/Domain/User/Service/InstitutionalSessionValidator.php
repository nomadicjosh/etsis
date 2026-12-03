<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\User\ValueObject\InstitutionalSessionContext;

interface InstitutionalSessionValidator
{
    public function permits(InstitutionalSessionContext $context): bool;
}
