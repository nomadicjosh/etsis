<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A transport result never means federal award/disbursement acceptance. No upstream response bodies. */
final readonly class FederalHandoff
{
    public function __construct(
        public EntityId $file,
        public string $transport,
        public string $status,
    ) {
        if (
            preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $transport) !== 1 ||
            !in_array(
                $status,
                ["ready_for_transfer", "submitted", "uncertain", "rejected"],
                true,
            )
        ) {
            throw new InvalidArgumentException(
                trans("The federal transport outcome is invalid."),
            );
        }
    }
}
