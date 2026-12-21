<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An unofficial transcript as HTML or PDF bytes for a staff reader or the signed-in owner. */
final readonly class UnofficialTranscriptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public bool $staff,
        public bool $continuingEducation,
        public bool $pdf,
        public ?string $layoutCode = null,
        public ?EntityId $calculationProfile = null,
        /** @var list<string> */ public array $assignments = [],
    ) {
    }
}
