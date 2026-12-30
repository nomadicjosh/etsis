<?php

declare(strict_types=1);

namespace Domain\Transfer\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/**
 * Where an imported transfer credit came from: the earlier system's record, the import record and job, the program
 * it was verified for, and the grade text the earlier system recorded. No equivalency rule is claimed.
 */
final class ImportedTransferSource
{
    public const array FIELDS = ['import_record_id', 'source', 'source_record', 'job_id', 'assignment_id',
        'recorded_grade'];

    /** @param mixed $s */
    public static function validate(mixed $s): void
    {
        if (!is_array($s) || count($s) !== count(self::FIELDS) || array_diff(array_keys($s), self::FIELDS) !== []) {
            throw new CorruptHistoryException();
        }
        try {
            foreach (['import_record_id', 'job_id', 'assignment_id'] as $key) {
                new EntityId($s[$key]);
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
        if (
            !is_string($s['source']) || preg_match('/^[a-z0-9._-]{1,80}$/D', $s['source']) !== 1 ||
            !is_string($s['source_record']) || trim($s['source_record']) === '' ||
            mb_strlen($s['source_record']) > 80 || preg_match('/[\x00-\x1F\x7F]/', $s['source_record']) === 1 ||
            ($s['recorded_grade'] !== null && (!is_string($s['recorded_grade']) ||
                trim($s['recorded_grade']) === '' || mb_strlen($s['recorded_grade']) > 40 ||
                preg_match('/[\x00-\x1F\x7F]/', $s['recorded_grade']) === 1))
        ) {
            throw new CorruptHistoryException();
        }
    }

    /** @param array<string,mixed> $s */
    public static function hash(array $s): string
    {
        self::validate($s);
        return hash('sha256', json_encode(array_merge(array_fill_keys(self::FIELDS, null), $s), JSON_THROW_ON_ERROR));
    }
}
