<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use function Codefy\Framework\Helpers\trans;

/** Actual incoming protocol and minimized matching result; no raw XML or historical result-shape change. */
final readonly class FederalResponse implements \JsonSerializable
{
    public function __construct(
        public string $protocol,
        #[\SensitiveParameter] private array $result
    ) {
        if (!in_array($protocol, ['cod-5.0d', 'cod-5.0e'], true)) {
            throw new \InvalidArgumentException(trans('The federal response protocol is unreviewed.'));
        }
    }

    public function result(): array
    {
        return $this->result;
    }

    public function __debugInfo(): array
    {
        return ['federal_response' => '[protected]'];
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new \LogicException(trans('Federal responses require protected artifact custody.'));
    }
}
