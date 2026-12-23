<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;

/** Reads back an accepted website form submission; records nothing. */
final readonly class SubmittedWebsiteFormQuery implements Query
{
    public function __construct(
        public string $page,
        public string $form,
        #[\SensitiveParameter] public string $csrf,
        #[\SensitiveParameter] public string $ticket,
        #[\SensitiveParameter] public array $answers,
        public string $honeypot,
    ) {
    }
}
