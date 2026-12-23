<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;

/** Issues a sealed submission ticket bound to the session; stores nothing. */
final readonly class WebsiteFormTicketQuery implements Query
{
    public function __construct(
        public string $page,
        public string $form,
        public string $locale,
        #[\SensitiveParameter] public string $csrf,
    ) {
    }
}
