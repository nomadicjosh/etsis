<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Reference data only; the native journey records assignments and decisions through HTTP. */
final class StudentProgramDecisionJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        $program = EntityId::generate();
        $sis->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'OTHER', 'title' => 'Fictional additional program',
        ]);
        return ['next_program' => $program->value];
    }
}
