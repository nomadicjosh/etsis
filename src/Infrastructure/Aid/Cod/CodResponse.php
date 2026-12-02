<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use function Codefy\Framework\Helpers\trans;

/** Restricted wire data. Queues and logs must carry private artifact references, never this object. */
final readonly class CodResponse implements \JsonSerializable
{
    public function __construct(#[\SensitiveParameter] private array $data)
    {
    }

    public function data(): array
    {
        return $this->data;
    }

    public function __debugInfo(): array
    {
        return ["COD" => "[protected response]"];
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new \LogicException(
            trans("Protected COD responses require private artifact custody."),
        );
    }
}
