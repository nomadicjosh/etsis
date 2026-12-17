<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Service\TaxFormRequestService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlTaxFormRequestRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\WorkflowRecoveryFixture;

final class TaxFormRequestTest extends TestCase
{
    private SisFixture $sis;
    private EntityId $student;
    private EntityId $owner;
    private EntityId $office;
    private EntityId $id;
    private TaxFormRequestService $service;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        $this->initialize(new SisFixture());
    }

    private function initialize(SisFixture $s): void
    {
        $this->sis = $s;
        $this->office = $s->access->actor;
        $this->owner = $s->user();
        $this->student = $s->student($this->owner)->id;
        $s->access->actor = $this->owner;
        $s->access->staff = false;
        $s->access->grants = [];
        $this->service = $this->service($s->audit);
        $this->id = EntityId::generate();
        $this->change('open');
    }

    private function service(AuditTrail $audit): TaxFormRequestService
    {
        $s = $this->sis;
        return new TaxFormRequestService(
            new SqlTaxFormRequestRepository($s->sql, $s->dropCipher),
            $s->admissions,
            new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator()),
            $s->access,
            $audit,
            $s->transactions,
            $s->clock,
        );
    }

    private function change(string $action, bool $staff = false): array
    {
        return $this->service->change($this->student, $this->id, 2025, 'copy', $action, $staff);
    }

    private function refuses(string $exception, callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected rejection.');
        } catch (\Exception $failure) {
            self::assertInstanceOf($exception, $failure);
        }
    }

    public function testOfficeReadsAndOwnerRetriesRefuseAChangedRequestDuringTheirAudit(): void
    {
        $access = $this->sis->access;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($access): void {
            $original = $access->actor;
            $staff = $access->staff;
            $access->actor = $this->owner;
            $access->staff = false;
            try {
                $this->change('cancelled');
            } finally {
                $access->actor = $original;
                $access->staff = $staff;
            }
        });
        $changing = $this->service($audit);
        $access->actor = $this->office;
        $access->staff = true;
        $this->refuses(ConcurrentModificationException::class, fn() => $changing->page(null));
        $this->refuses(ConcurrentModificationException::class, fn() => $changing->review($this->id));
        self::assertSame('open', $this->service->review($this->id)['status']);
        $access->actor = $this->owner;
        $access->staff = false;
        $this->refuses(ConcurrentModificationException::class, fn() =>
            $changing->change($this->student, $this->id, 2025, 'copy', 'open', false));
        self::assertSame('open', $this->service->receipt($this->id, $this->student)['status']);
    }

    public function testOneRequestPerKindAndYearWithStableRetriesAndCompetingOfficeDecisions(): void
    {
        $service = $this->service;
        self::assertSame([$this->change('open')], $service->page($this->student)['items']);
        $this->refuses(ConcurrentModificationException::class, fn() =>
            $service->change($this->student, EntityId::generate(), 2025, 'copy', 'open', false));
        $this->refuses(ConcurrentModificationException::class, fn() =>
            $service->change($this->student, $this->id, 2024, 'copy', 'open', false));
        $this->refuses(InvalidArgumentException::class, fn() =>
            $service->change($this->student, EntityId::generate(), 2027, 'copy', 'open', false));
        $this->refuses(AccessDeniedException::class, fn() => $this->change('mailed'));
        $this->sis->access->actor = $this->office;
        $this->sis->access->staff = true;
        self::assertCount(1, $service->page(null)['items']);
        self::assertNull($service->receipt($this->id, null));
        self::assertArrayHasKey('institutional_id', $service->review($this->id));
        $this->refuses(InvalidArgumentException::class, fn() => $this->change('reviewed', true));
        $closed = $this->change('mailed', true);
        self::assertSame($closed, $this->change('mailed', true));
        self::assertSame($closed, $service->receipt($this->id, null));
        self::assertSame([], $service->page(null)['items']);
        $this->refuses(RecordNotFoundException::class, fn() => $service->review($this->id));
        $this->sis->access->actor = $this->sis->user();
        self::assertNull($service->receipt($this->id, null));
        $this->refuses(ConcurrentModificationException::class, fn() => $this->change('mailed', true));
        $this->sis->access->actor = $this->owner;
        self::assertSame($closed, $this->change('open'));
        self::assertSame($closed, $service->receipt($this->id, $this->student));
        self::assertNull($service->receipt(EntityId::generate(), $this->student));
        $this->refuses(ConcurrentModificationException::class, fn() => $this->change('cancelled'));
    }

    public function testOfficeNeedsEveryGrantAndCannotActForSelfOrRelinkedOwner(): void
    {
        $access = $this->sis->access;
        $access->actor = $this->office;
        $permissions = ['sis:student:read', 'sis:finance:read', 'sis:finance:tax-forms'];
        foreach ($permissions as $permission) {
            $access->grants = array_diff($permissions, [$permission]);
            $this->refuses(AccessDeniedException::class, fn() => $this->service->page(null));
            $this->refuses(AccessDeniedException::class, fn() => $this->service->review($this->id));
            $this->refuses(AccessDeniedException::class, fn() => $this->service->receipt($this->id, null));
            $this->refuses(AccessDeniedException::class, fn() => $this->change('mailed', true));
        }
        $access->grants = $permissions;
        $this->refuses(AccessDeniedException::class, fn() => $this->service->page($this->student));
        $access->actor = $this->owner;
        self::assertSame([], $this->service->page(null)['items']);
        $this->refuses(AccessDeniedException::class, fn() => $this->change('mailed', true));
        $other = $this->sis->user();
        $this->sis->sql->update('sis_persons', ['owner_user_id' => $other->value], [
            'owner_user_id' => $this->owner->value,
        ]);
        $this->refuses(AccessDeniedException::class, fn() => $this->change('cancelled'));
        $access->actor = $other;
        self::assertSame([], $this->service->page($this->student)['items']);
        self::assertNull($this->service->receipt($this->id, $this->student));
        $this->refuses(RecordNotFoundException::class, fn() => $this->change('cancelled'));
        $access->actor = $this->office;
        self::assertSame([], $this->service->page(null)['items']);
        $this->refuses(RecordNotFoundException::class, fn() => $this->change('mailed', true));
    }

    public function testSealedRequestCannotBeMovedBetweenRows(): void
    {
        $next = EntityId::generate();
        $this->service->change($this->student, $next, 2025, 'correction', 'open', false);
        $sql = $this->sis->sql;
        $sealed = $sql->rows('sis_tax_form_requests', ['id' => $next->value], 1)[0]['sealed_data'];
        self::assertStringNotContainsString('correction', $sealed);
        $sql->update('sis_tax_form_requests', ['sealed_data' => $sealed], ['id' => $this->id->value]);
        $this->expectException(CorruptHistoryException::class);
        $this->change('cancelled');
    }

    public function testPrivatePagesAreBoundedAndCancelledRequestsLeaveTheOfficeQueue(): void
    {
        for ($year = 2015; $year < 2025; $year++) {
            $this->service->change($this->student, EntityId::generate(), $year, 'copy', 'open', false);
        }
        $page = $this->service->page($this->student);
        self::assertCount(10, $page['items']);
        $next = $this->service->page($this->student, new EntityId($page['next_after']));
        self::assertCount(1, $next['items']);
        self::assertNull($next['next_after']);
        self::assertSame($this->change('cancelled'), $this->change('cancelled'));
        $this->sis->access->actor = $this->office;
        $this->sis->access->staff = true;
        self::assertNull($this->service->page(null)['next_after']);
        $this->refuses(ConcurrentModificationException::class, fn() => $this->change('contact', true));
    }

    public function testOfficeDoesNotUseARelinkedRequestAsTheNextPageIndicator(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new WorkflowRecoveryFixture();
        try {
            $this->initialize($workflow->sis);
            $this->verifyLookahead();
        } finally {
            $workflow->close();
        }
    }

    private function verifyLookahead(): void
    {
        $s = $this->sis;
        foreach (range(1, 9) as $number) {
            $id = new EntityId(sprintf('%026d', $number));
            $this->service->change($this->student, $id, 2015 + $number, 'copy', 'open', false);
        }
        $otherOwner = $s->user();
        $otherStudent = $s->student($otherOwner);
        $later = new EntityId('7ZZZZZZZZZZZZZZZZZZZZZZZZZ');
        $s->access->actor = $otherOwner;
        $this->service->change($otherStudent->id, $later, 2025, 'copy', 'open', false);
        $s->access->actor = $this->office;
        $s->access->staff = true;
        $first = $this->service->page(null);
        self::assertCount(10, $first['items']);
        $next = $this->service->page(null, new EntityId($first['next_after']));
        self::assertSame([$later->value], array_column($next['items'], 'id'));
        $replacement = $s->user();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function () use ($s, $otherStudent, $replacement): void {
            $s->sql->update(
                'sis_persons',
                ['owner_user_id' => $replacement->value],
                ['id' => $otherStudent->personId->value]
            );
        });
        $this->refuses(RecordNotFoundException::class, fn() => $this->service($audit)->page(null));
        self::assertSame($first, $this->service->page(null));
    }
}
