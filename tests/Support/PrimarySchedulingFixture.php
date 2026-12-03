<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Audit\Repository\AuditTrail;
use Domain\HumanResources\JobDefinition;
use Domain\HumanResources\Service\PrimaryPositionSchedulingService;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

final class PrimarySchedulingFixture
{
    public SisFixture $s;
    public EntityId $employee;
    public EntityId $owner;
    public EntityId $one;
    public EntityId $two;

    public function __construct(bool $current = true)
    {
        require_once __DIR__ . '/SisFixture.php';
        $s = $this->s = new SisFixture();
        $this->owner = $s->user();
        $student = $s->student($this->owner);
        $this->employee = $s->timesheetService()->addEmployee($student->personId, 'Fictional assistant');
        $job = new JobDefinition(EntityId::generate(), 'LIB', 'Fictional library', 'USD', 'hourly', true);
        $s->hrLibrary()->save($job, null);
        $this->one = EntityId::generate();
        $this->two = EntityId::generate();
        foreach ([$this->one, $this->two] as $id) {
            $s->positions()->assign(
                $this->employee,
                $id,
                $job->id,
                0,
                null,
                '2026-08-01',
                null,
                2500,
                1200,
                'Fictional position agreement.'
            );
        }
        if ($current) {
            $this->immediate($this->one);
        }
    }

    public function service(?AuditTrail $audit = null): PrimaryPositionSchedulingService
    {
        return new PrimaryPositionSchedulingService(
            $this->s->timesheetService(),
            $this->s->primaryPositionLedger(),
            $this->s->positionLedger(),
            $this->s->employmentDatesLedger(),
            $this->s->access,
            new ReviewProof($this->s->dropCipher, $this->s->clock),
            $audit ?? $this->s->audit,
            $this->s->clock
        );
    }

    public function immediate(?EntityId $position): void
    {
        $service = $this->s->primaryPositions();
        $args = [$this->employee, EntityId::generate(), $service->get($this->employee)['version'],
            $position, $position === null ? null : 1, 'Fictional present primary designation.'];
        $r = $service->review(...$args);
        $service->confirm(...[...$args, $r['review_token']]);
    }

    public function review(?EntityId $position, ?string $on = '2026-09-01', string $action = 'scheduled'): array
    {
        $args = [$this->employee, EntityId::generate(), $this->s->primaryPositions()->get($this->employee)['version'],
            $action, $position, $position === null ? null : 1, $on, 'Fictional verified future primary change.'];
        return ['args' => $args, 'review' => $this->service()->review(...$args)];
    }

    public function confirm(array $review, ?AuditTrail $audit = null): array
    {
        return $this->service($audit)->confirm(...[...$review['args'], $review['review']['review_token']]);
    }
}
