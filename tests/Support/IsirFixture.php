<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\IsirLedger;
use Domain\Aid\Service\IsirService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlIsirRepository;

final class IsirFixture
{
    public \SisFixture $sis;
    public IsirLedger $ledger;
    public IsirService $service;
    public SqlAccessRepository $roles;
    public \Domain\Person\Person $person;

    public function __construct(?\SisFixture $fixture = null)
    {
        require_once __DIR__ . '/SisFixture.php';
        $s = $this->sis = $fixture ?? new \SisFixture();
        $s->registrationService();
        $s->sql->update('users', ['sign_in_enabled' => 1, 'token' => 'fictional-isir-token',
            'password' => 'fictional-isir-hash'], ['user_id' => $s->access->actor->value]);
        $this->roles = new SqlAccessRepository($s->sql);
        foreach (
            [
            IsirService::READ, IsirService::IMPORT, IsirService::REVIEW, 'sis:student:read', 'sis:import:manage',
            \Domain\Aid\Service\IsirAuthority::VERIFY, \Domain\Aid\Service\IsirAuthority::REPORT,
            \Domain\Aid\Service\IsirAuthority::RESOLVE,
            ] as $duty
        ) {
            $p = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $this->roles->assign(GrantKind::UserPermission, $s->access->actor, new EntityId($p['id']), true);
        }
        $this->person = $s->legacyPerson($s->access->actor, 'Fictional', 'Applicant');
        $this->ledger = new IsirLedger(
            new SqlIsirRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        $this->service = $this->make();
    }
    public function make(?AuditTrail $audit = null): IsirService
    {
        $s = $this->sis;
        return new IsirService(
            $this->ledger,
            $s->admissions,
            new \Domain\Aid\Service\IsirAuthority($s->access, $this->roles),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new \Domain\Aid\Service\IsirCoordination($this->ledger)
        );
    }
    public function verification(?AuditTrail $audit = null): \Domain\Aid\Service\IsirCaseService
    {
        $s = $this->sis;
        return new \Domain\Aid\Service\IsirCaseService(
            $this->ledger,
            $s->admissions,
            new \Domain\Aid\Service\IsirAuthority($s->access, $this->roles),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new \Domain\Aid\Service\IsirCoordination($this->ledger),
        );
    }

    public static function source(int $number = 1): array
    {
        return ['year' => 2026, 'application_uuid' => '11111111-2222-3333-4444-555555555555',
            'transaction_uuid' => sprintf('aaaaaaaa-bbbb-cccc-dddd-%012d', $number),
            'person_uuid' => '99999999-8888-7777-6666-555555555555', 'number' => $number,
            'processed_on' => '2026-08-09', 'given_name' => 'Fictional', 'family_name' => 'Applicant',
            'birth_date' => '2005-03-19', 'sai' => -1500, 'verification' => '', 'c_flag' => false,
            'rejects' => [], 'status' => 'Processed', 'school_code' => '012345',
            'source_reference' => 'FICTIONAL.BATCH.001'];
    }
    public function decide(EntityId $id, int $version, string $action, string $choice): array
    {
        $reason = 'Fictional independent institutional review.';
        $r = $this->service->review($id, $version, $action, $choice, $reason, $action === 'matched');
        return $this->service->confirm(
            $id,
            $version,
            $action,
            $choice,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token'],
            $action === 'matched'
        );
    }
}
