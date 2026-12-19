<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Assistance bounded context: binds the ports declared under Domain\Assistance. */
final class AssistanceServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Assistance\Service\AuthoringAssistant::class =>
                \Infrastructure\Assistance\ConfiguredAuthoringAssistant::class,
        ];
    }
}
