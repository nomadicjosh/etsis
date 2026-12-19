<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** EnrollmentAgreement bounded context: binds the ports declared under Domain\EnrollmentAgreement. */
final class EnrollmentAgreementServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\EnrollmentAgreement\Repository\AgreementRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAgreementRepository::class,
            \Domain\EnrollmentAgreement\Service\AgreementRenderer::class =>
                \Infrastructure\Documents\EnrollmentAgreementRenderer::class,
        ];
    }
}
