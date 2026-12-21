<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Student\Service\StudentDirectoryPrivacy;

final readonly class AdvisedDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $advisors, private StudentDirectoryPrivacy $privacy)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisedDirectoryPrivacyQuery|Query $query): array
    {
        /** @var AdvisedDirectoryPrivacyQuery $query */
        $q = $query;
        $actor = $this->advisors->requireAdvisor($q->student, $q->pursuit);
        $notice = $this->privacy->read($q->student);
        if ($this->advisors->requireAdvisor($q->student, $q->pursuit)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return ['pursuit_id' => $q->pursuit->value] + $notice;
    }
}
