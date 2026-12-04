<?php

declare(strict_types=1);

namespace Domain\Transfer\ValueObject;

use DateTimeImmutable;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

/** One confirmation instruction; retrying requires its original identity and complete inputs. */
final readonly class TransferAwardRequest
{
    public function __construct(
        public EntityId $operation,
        public EntityId $student,
        public EntityId $equivalencyId,
        public EntityId $institution,
        public EntityId $term,
        public DateTimeImmutable $completedOn,
        public int $gradeRank,
        public string $revision,
        public EntityId $courseVersion,
        public ?EntityId $assignment,
    ) {
    }

    public function awardId(): EntityId
    {
        return DerivedIdentity::from($this->operation, 'transfer.award');
    }

    public function creditId(): EntityId
    {
        return DerivedIdentity::from($this->operation, 'transfer.credit');
    }

    public function fingerprint(EntityId $actor): string
    {
        return hash('sha256', json_encode([
            'transfer.award', $this->operation->value, $actor->value, $this->student->value,
            $this->equivalencyId->value, $this->institution->value, $this->term->value,
            $this->completedOn->format('Y-m-d'), $this->gradeRank, $this->revision,
            $this->courseVersion->value, $this->assignment?->value,
        ], JSON_THROW_ON_ERROR));
    }
}
