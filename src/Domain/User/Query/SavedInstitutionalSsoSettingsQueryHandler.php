<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalSsoSettingsService;

/** The service authorizes the reader and takes its locks. */
final readonly class SavedInstitutionalSsoSettingsQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalSsoSettingsService $settings)
    {
    }

    public function handle(SavedInstitutionalSsoSettingsQuery|Query $query): array
    {
        /** @var SavedInstitutionalSsoSettingsQuery $m */
        $m = $query;
        return $this->settings->confirmed(
            $m->provider,
            $m->version,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token,
        );
    }
}
