<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Catalog\Service\PublishedProgramReader;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentPrimaryProgramLedger;
use Domain\Student\Student;

/** Verified program/cohort evidence shared by whole-record and explicitly selected transcript copies. */
final readonly class TranscriptProgramSource
{
    public function __construct(
        private StudentRecordRepository $students,
        private StudentPrimaryProgramLedger $primary,
        private TranscriptPursuitSource $pursuits,
        private PublishedProgramReader $definitions,
    ) {
    }

    public function context(Student $student, ?EntityId $assignment, HistoryReadBudget $budget): array
    {
        $context = $assignment === null ? $this->primary->documentContext($student, $budget)
        : $this->pursuits->context($student->id, $assignment, $budget);
        $programId = new EntityId($context['program_id']);
        $catalog = $this->students->primaryCatalog($student->id, new EntityId($context['assignment_id']));
        if (
            $catalog !== null
            && ($catalog['catalog_program_id'] !== $programId->value || !$catalog['catalog_published'])
        ) {
            throw new CorruptHistoryException();
        }
        $cohort = $context['source']['cohort'] ?? null;
        if (
            $cohort !== null &&
            ($catalog === null ||
            ((int) $catalog['binding_version'] === 0 &&
                ($catalog['id'] !== $cohort['catalog_id'] ||
                $catalog['year_id'] !== $cohort['year_id'] ||
                    $catalog['year_code'] !== $cohort['year_code'] ||
                    (int) $catalog['revision'] !== $cohort['revision'])))
        ) {
            throw new CorruptHistoryException();
        }
        $definition = $catalog === null ? null : $this->definitions->version(
            $programId,
            new EntityId($catalog['year_id']),
            new EntityId($catalog['id']),
            $budget
        );
        if (
            $definition !== null && ((int) $catalog['revision'] !== $definition['catalog_revision']
            || $catalog['year_code'] !== $definition['academic_year_code'])
        ) {
            throw new CorruptHistoryException();
        }
        $label = $definition['definition']
        ?? ($context['cohort'] ?? $context['source'] ?? $context['selection'] ?? null);
        $program = $label === null ? $this->students->program($programId)
        : ['id' => $programId->value, 'code' => $label['code'] ?? $label['program_code'],
                'title' => $label['title'] ?? $label['program_title']];
        return ['program' => $program, 'catalog' => $catalog,
            'program_verification' => [
                'assignment_id' => $context['assignment_id'], 'status' => $context['status'],
                'primary_version' => $context['primary_version'] ?? null,
                'assignment_version' => $context['stream_version'],
                'earlier_history_unknown' => $context['earlier_history_unknown']
                    || ($context['primary_earlier_history_unknown'] ?? false),
                'labels_retained' => $label !== null, 'definition_recorded' => $definition !== null,
                'definition_version' => $definition['stream_version'] ?? null,
                'cohort_history_recorded' => $context['cohort_version'] !== null,
            ],
            'academic_level' => $label['classifications']['academic_level'] ?? null,
            'work_scope' => $assignment === null ? null : [
                'assignment_id' => $context['assignment_id'], 'basis' => 'recorded_ownership',
                'entry_term_id' => $context['entry_term_id'],
                'entry_term_code' => $context['source']['entry_term_code']
                    ?? $this->students->term(new EntityId($context['entry_term_id']))['code'],
                'entry_term_label_retained' => isset($context['source']['entry_term_code']),
            ],
        ];
    }
}
