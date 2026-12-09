<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Repository;

use Domain\Shared\ValueObject\EntityId;

interface AgreementRepository
{
    public function find(bool $template, EntityId $id): ?array;
    public function save(bool $template, EntityId $id, array $data, int $expected): void;
    public function page(
        bool $templates,
        ?EntityId $student = null,
        ?EntityId $after = null,
        ?EntityId $term = null,
        bool $currentRead = false
    ): array;
    public function termLabel(EntityId $term): string;
    public function terms(?EntityId $after = null): array;
    public function storeDocument(EntityId $agreement, string $kind, string $content): void;
    public function document(EntityId $agreement, string $kind): string;
}
