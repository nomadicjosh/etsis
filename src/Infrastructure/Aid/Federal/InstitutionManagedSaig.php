<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Federal;

use Domain\Aid\Service\FederalExchangeTransport;
use Domain\Aid\Service\FederalFileStorage;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\FederalHandoff;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Retains an immutable private handoff. An institution's approved SAIG software performs actual transfer. */
final readonly class InstitutionManagedSaig implements FederalExchangeTransport
{
    public function __construct(private FederalFileStorage $files)
    {
    }

    public function name(): string
    {
        return "saig";
    }

    public function dispatch(FederalFile $file): FederalHandoff
    {
        if ($file->direction !== "outbound") {
            throw new InvalidArgumentException(
                trans(
                    "Only an outbound federal file can be prepared for SAIG transfer.",
                ),
            );
        }
        $this->files->retain($file);
        return new FederalHandoff(
            $file->id,
            $this->name(),
            "ready_for_transfer",
        );
    }
}
