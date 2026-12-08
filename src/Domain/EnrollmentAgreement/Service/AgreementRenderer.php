<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Service;

interface AgreementRenderer
{
    public function html(string $id, #[\SensitiveParameter] array $agreement): string;
    public function pdf(#[\SensitiveParameter] string $html): string;
}
