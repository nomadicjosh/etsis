<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\NewsletterService;
use Domain\WebsiteForms\Service\WebsiteFormRoutingService;
use Domain\WebsiteForms\ValueObject\WebsiteFormDefinition;

final readonly class WebsiteFormPreviewDefinitionQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormRoutingService $routing,
        private NewsletterService $newsletters,
    ) {
    }

    public function handle(WebsiteFormPreviewDefinitionQuery|Query $query): array
    {
        /** @var WebsiteFormPreviewDefinitionQuery $query */
        $definition = new WebsiteFormDefinition($query->definition);
        $this->routing->validateDepartment($definition->facts['department_id']);
        $this->newsletters->validateBinding($definition->facts['newsletter']);
        return $definition->facts;
    }
}
