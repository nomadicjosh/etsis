<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use JsonSerializable;
use LogicException;

use function Codefy\Framework\Helpers\trans;

/** Only metadata and the explicitly minimized preview may be presented to an authorized reviewer. */
final readonly class FederalSubmission implements JsonSerializable
{
    public function __construct(
        public FederalFile $file,
        public array $basis,
        public array $preview,
    ) {
    }

    public function __debugInfo(): array
    {
        return ["federal_submission" => "[protected]"];
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new LogicException(
            trans("Federal submissions require protected custody."),
        );
    }
}
