<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Lms\Service\MoodleGradeImportService;
use Domain\Shared\ValueObject\EntityId;

/** Record the reviewed decision on an imported result. */
final readonly class DecideMoodleGradeCommand implements Command
{
    /** The longest review token a browser may send. */
    public const int REVIEW_TOKEN_LIMIT = MoodleGradeImportService::REVIEW_TOKEN_LIMIT;

    public function __construct(
        public EntityId $section,
        public EntityId $candidate,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
