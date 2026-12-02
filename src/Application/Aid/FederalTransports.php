<?php

declare(strict_types=1);

namespace Application\Aid;

use Domain\Aid\Service\FederalExchangeTransport;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Explicit installed adapters only. Institution-managed SAIG remains the default route. */
final readonly class FederalTransports implements \Domain\Aid\Service\FederalTransportCatalog
{
    private array $transports;

    public function __construct(
        FederalExchangeTransport $saig,
        iterable $optional = [],
    ) {
        if ($saig->name() !== "saig") {
            throw new InvalidArgumentException(
                trans(
                    "The primary federal exchange route must be institution-managed SAIG.",
                ),
            );
        }
        $transports = ["saig" => $saig];
        foreach ($optional as $transport) {
            if (
                !($transport instanceof FederalExchangeTransport) ||
                preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $transport->name()) !==
                    1 ||
                isset($transports[$transport->name()]) ||
                count($transports) >= 10
            ) {
                throw new InvalidArgumentException(
                    trans(
                        "Optional federal exchange adapters require unique installed provider names.",
                    ),
                );
            }
            $transports[$transport->name()] = $transport;
        }
        $this->transports = $transports;
    }

    public function available(): array
    {
        return array_keys($this->transports);
    }

    public function select(string $name = "saig"): FederalExchangeTransport
    {
        return $this->transports[$name] ??
        throw new InvalidArgumentException(
            trans(
                "The selected federal exchange provider is not installed and enabled.",
            ),
        );
    }
}
