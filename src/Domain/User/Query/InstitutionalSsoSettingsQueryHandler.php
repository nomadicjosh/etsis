<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalSsoSettingsService;

/** The service authorizes the reader and takes its locks. */
final readonly class InstitutionalSsoSettingsQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalSsoSettingsService $settings)
    {
    }

    public function handle(InstitutionalSsoSettingsQuery|Query $query): array
    {
        return $this->settings->view();
    }
}
