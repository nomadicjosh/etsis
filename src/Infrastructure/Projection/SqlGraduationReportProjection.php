<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Graduation\GraduationCase;
use Domain\Graduation\ValueObject\GraduationSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\SqlRecords;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/** Curated current graduation facts. The protected journal remains the historical authority. */
final readonly class SqlGraduationReportProjection
{
    public const array FIELDS = ['id', 'student_id', 'person_id', 'status', 'ever_awarded',
        'credential_id', 'awarded_on', 'credential_title', 'honors', 'program_id', 'program_code',
        'program_title', 'term_id', 'term_code', 'position', 'head_hash', 'source_hash'];

    public function __construct(private SqlRecords $sql, private ProtectedEventCodec $codec)
    {
    }

    public function current(EntityId $pursuit): ?array
    {
        return $this->sql->rows('sis_graduation_report_index', ['id' => $pursuit->value], 1)[0] ?? null;
    }

    /** Runs inside the actual decision transaction, after its protected append and verified replay. */
    public function advance(GraduationCase $root, int $expected, ?array $previousCase): void
    {
        $id = new EntityId((string) $root->aggregateId());
        $previous = $this->current($id);
        if ($expected === 0) {
            if ($previous !== null || $previousCase !== null) {
                throw new CorruptHistoryException();
            }
        } else {
            if ($previous === null) {
                throw new ValidationException([['field' => 'graduation', 'message' => trans(
                    'Graduation reporting needs operator reconciliation before this decision can change.',
                )]]);
            }
            $verified = $this->verified($previous);
            if (
                $previousCase === null || $verified['position'] !== $expected
                || (int) $previousCase['version'] !== $expected
                || $verified['student_id'] !== $previousCase['student_id']
                || $verified['source_hash'] !== $previousCase['source_hash']
            ) {
                throw new CorruptHistoryException();
            }
        }
        $head = $this->sql->rows('sis_history_streams', [
            'stream_type' => 'graduation', 'aggregate_id' => $id->value,
        ], 1)[0] ?? throw new CorruptHistoryException();
        if ((int) $head['version'] !== $root->playhead() || $root->playhead() !== $expected + 1) {
            throw new CorruptHistoryException();
        }
        $this->replace(self::fromRoot($root, $head['head_hash']), $previous);
    }

    public static function fromRoot(GraduationCase $root, string $headHash): array
    {
        $state = $root->state();
        $credential = $state['credential'];
        $proposal = $credential['proposal'] ?? null;
        $status = $credential !== null ? 'conferred' : match (true) {
            $state['eligibility'] !== null => $state['eligibility']['eligible']
            ? 'reviewed_eligible' : 'reviewed_ineligible',
            ($root->receipt($state['decision_id'])['action'] ?? null) === 'revoke' => 'revoked',
            default => throw new CorruptHistoryException(),
        };
        return ['id' => (string) $root->aggregateId(), 'student_id' => $state['student_id'],
            'person_id' => $state['person_id'], 'status' => $status,
            'ever_awarded' => (int) $state['ever_awarded'], 'credential_id' => $credential['id'] ?? null,
            'awarded_on' => $proposal['awarded_on'] ?? null, 'credential_title' => $proposal['title'] ?? null,
            'honors' => $proposal['honors'] ?? null, 'program_id' => $credential['program']['id'] ?? null,
            'program_code' => $credential['program']['code'] ?? null,
            'program_title' => $credential['program']['title'] ?? null,
            'term_id' => $proposal['term_id'] ?? null, 'term_code' => $credential['term']['code'] ?? null,
            'position' => $root->playhead(), 'head_hash' => $headHash,
            'source_hash' => GraduationSchema::hash($state)];
    }

    public function verified(#[\SensitiveParameter] array $row): array
    {
        try {
            $plain = $this->normalize(array_intersect_key($row, array_flip(self::FIELDS)));
            $sealed = $this->codec->open('readmodel.graduation', $row['sealed_state']);
            if (ProtectedEventCodec::canonical($plain) !== ProtectedEventCodec::canonical($sealed)) {
                throw new CorruptHistoryException();
            }
            return $plain;
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
    }

    /** Only complete authenticated replay may deliberately install an older missing/damaged projection. */
    public function replace(#[\SensitiveParameter] array $plain, #[\SensitiveParameter] ?array $previous): void
    {
        $plain = $this->normalize($plain);
        $id = new EntityId($plain['id']);
        if ($this->current($id) !== $previous) {
            throw new ConcurrentModificationException('The graduation reporting projection changed.');
        }
        $row = $plain + ['sealed_state' => $this->codec->seal('readmodel.graduation', $plain)];
        if ($previous === null) {
            $this->sql->insert('sis_graduation_report_index', $row);
        } else {
            unset($row['id']);
            if (
                $this->sql->update('sis_graduation_report_index', $row, ['id' => $id->value,
                'position' => $previous['position'], 'head_hash' => $previous['head_hash']]) !== 1
            ) {
                throw new ConcurrentModificationException('The graduation reporting projection changed.');
            }
        }
    }

    private function normalize(#[\SensitiveParameter] array $plain): array
    {
        if (count($plain) !== count(self::FIELDS) || array_diff(array_keys($plain), self::FIELDS) !== []) {
            throw new CorruptHistoryException();
        }
        foreach (['id', 'student_id', 'person_id'] as $key) {
            new EntityId($plain[$key]);
        }
        foreach (['position', 'ever_awarded'] as $key) {
            if (
                !is_int($plain[$key]) && (!is_string($plain[$key])
                || preg_match('/^(0|[1-9][0-9]*)$/D', $plain[$key]) !== 1)
            ) {
                throw new CorruptHistoryException();
            }
            $plain[$key] = (int) $plain[$key];
        }
        if (
            $plain['position'] < 1 || $plain['position'] > 2000000000
            || !in_array($plain['ever_awarded'], [0, 1], true)
            || !in_array($plain['status'], ['reviewed_eligible', 'reviewed_ineligible', 'conferred', 'revoked'], true)
        ) {
            throw new CorruptHistoryException();
        }
        foreach (['head_hash', 'source_hash'] as $key) {
            if (!is_string($plain[$key]) || preg_match('/^[a-f0-9]{64}$/D', $plain[$key]) !== 1) {
                throw new CorruptHistoryException();
            }
        }
        $credentialFields = ['credential_id', 'awarded_on', 'credential_title', 'honors', 'program_id',
            'program_code', 'program_title', 'term_id', 'term_code'];
        if ($plain['status'] !== 'conferred') {
            foreach ($credentialFields as $key) {
                if ($plain[$key] !== null) {
                    throw new CorruptHistoryException();
                }
            }
            if ($plain['status'] === 'revoked' && $plain['ever_awarded'] !== 1) {
                throw new CorruptHistoryException();
            }
        } else {
            if ($plain['ever_awarded'] !== 1) {
                throw new CorruptHistoryException();
            }
            foreach (['credential_id', 'program_id', 'term_id'] as $key) {
                new EntityId($plain[$key]);
            }
            \Domain\Registration\ValueObject\SectionDefinitionV1::assertDate($plain['awarded_on']);
            foreach (
                ['credential_title' => 200, 'honors' => 200, 'program_code' => 100,
                'program_title' => 300, 'term_code' => 100] as $key => $limit
            ) {
                GraduationSchema::text($plain[$key], $limit, $key === 'honors');
            }
        }
        return $plain;
    }
}
