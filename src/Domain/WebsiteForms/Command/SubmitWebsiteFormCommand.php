<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;

/** Accepts a public website form submission. */
final readonly class SubmitWebsiteFormCommand implements Command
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
