<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\StatementCertificationService;

final readonly class CertifyStatementCommandHandler implements CommandHandler
{
    public function __construct(
        private StatementCertificationService $certifications,
    ) {
    }

    public function handle(CertifyStatementCommand|Command $command): void
    {
        /** @var CertifyStatementCommand $command */
        $q = $command;
        $this->certifications->confirm(
            $q->id,
            $q->version,
            $q->statement,
            $q->statementVersion,
            $q->action,
            $q->reason,
            $q->attested,
            $q->operation,
            $q->token,
        );
    }
}
