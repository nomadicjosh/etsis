<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Portal\ValueObject\PublicationWindow;

/** Reviews a page publication action and seals its proof; stores nothing. */
final readonly class ReviewWebsitePageQuery implements Query
{
    public function __construct(
        public string $page,
        public string $action,
        public string $revision,
        public PublicationWindow $window,
        public ?string $note,
    ) {
    }
}
