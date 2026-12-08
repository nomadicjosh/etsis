<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Service\DirectoryPrivacyLedger;
use Domain\Person\Service\DirectoryPrivacyService;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\Service\ReceivedDirectoryPrivacyService;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\ReviewProof;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use EventStoreFixture;
use SisFixture;

final class DirectoryPrivacyFixture
{
    public static function ledger(SisFixture $sis): DirectoryPrivacyLedger
    {
        return new DirectoryPrivacyLedger(EventStoreFixture::history($sis->connection->queryBuilder()));
    }

    public static function owner(SisFixture $s, ?AuditTrail $audit = null): DirectoryPrivacyService
    {
        return new DirectoryPrivacyService(
            new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator()),
            $s->admissions,
            new SqlPersonProfileRepository($s->sql),
            new SqlStudentRecordRepository($s->sql),
            $s->profileLedger(),
            $s->restrictionLedger(),
            self::ledger($s),
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock
        );
    }

    public static function staff(
        SisFixture $s,
        ?AuditTrail $audit = null,
        ?StudentAccess $access = null,
    ): ReceivedDirectoryPrivacyService {
        $access ??= $s->access;
        return new ReceivedDirectoryPrivacyService(
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            new SqlPersonProfileRepository($s->sql),
            new PersonProfileAccess(
                new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator()),
                $s->admissions,
                new SqlAccessRepository($s->sql),
                $access
            ),
            $s->profileLedger(),
            $s->restrictionLedger(),
            self::ledger($s),
            $access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }
}
