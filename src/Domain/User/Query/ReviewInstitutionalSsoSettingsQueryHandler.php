<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalSsoSettingsService;

/** The service authorizes the reader and takes its locks. */
final readonly class ReviewInstitutionalSsoSettingsQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalSsoSettingsService $settings)
    {
    }

    public function handle(ReviewInstitutionalSsoSettingsQuery|Query $query): array
    {
        /** @var ReviewInstitutionalSsoSettingsQuery $m */
        $m = $query;
        return $this->settings->review(
            $m->provider,
            $m->version,
            $m->input,
            $m->reason,
        );
    }
}
