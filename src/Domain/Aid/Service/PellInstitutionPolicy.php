<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

/** Approved institution participation/routing configuration; contains no transport credentials. */
interface PellInstitutionPolicy
{
    public function forYear(int $year): array;
}
