<?php

declare(strict_types=1);

namespace Domain\Reporting\ValueObject;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;

final readonly class ReportPageRevision
{
    public string $value;

    /** @param array<string, mixed> $page */
    public function __construct(
        EntityId $actor,
        EntityId $report,
        string|int|null $cursor,
        array $page,
    ) {
        $this->value = hash('sha256', json_encode([
            $actor->value,
            $report->value,
            $cursor,
            $page,
        ], JSON_THROW_ON_ERROR));
    }

    public function requireMatch(string $revision): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $revision)) {
            throw new ValidationException([[
                'field' => 'export_revision',
                'message' => 'Review the report page before downloading.',
            ]]);
        }
        if (!hash_equals($this->value, $revision)) {
            throw new ConcurrentModificationException('The report page changed.');
        }
    }
}
