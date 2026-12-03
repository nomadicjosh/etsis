<?php

declare(strict_types=1);

namespace Domain\Registration\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use InvalidArgumentException;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Retains current operational settings separately from the original registration basis. */
final readonly class ReinstatementOfferingReview
{
    public const array FIELDS = ['capacity', 'web_registration', 'fee_minor', 'faculty_user_id'];

    public function __construct(public array $facts)
    {
        if (
            count($facts) !== (array_key_exists('publications', $facts) ? 3 : 2)
            || array_diff(array_keys($facts), ['original', 'current', 'publications']) !== []
            || !is_array($facts['original'] ?? null) || !is_array($facts['current'] ?? null)
        ) {
            throw new InvalidArgumentException(trans('Retain complete original and current offering facts.'));
        }
        EnrollmentEventSchema::source($facts['original']);
        EnrollmentEventSchema::source($facts['current']);
        foreach ($facts['original'] as $field => $value) {
            if (!in_array($field, self::FIELDS, true) && $facts['current'][$field] !== $value) {
                throw new InvalidArgumentException(trans(
                    'Reinstatement requires the original course publication, offering identity, '
                    . 'delivery mode and currency. Review other amendments with the registrar.'
                ));
            }
        }
        if (array_key_exists('publications', $facts)) {
            $this->validatePublications();
        }
    }

    private function validatePublications(): void
    {
        $publications = $this->facts['publications'];
        if (
            !is_array($publications) || count($publications) !== 2
            || array_diff(array_keys($publications), ['original', 'current']) !== []
        ) {
            throw new InvalidArgumentException(trans('Retain both verified offering publications.'));
        }
        $original = $this->publication($publications['original']);
        $current = $this->publication($publications['current']);
        if ($original->section->value !== $current->section->value) {
            throw new InvalidArgumentException(trans('Keep the original section identity during reinstatement.'));
        }
        foreach (['original' => $original, 'current' => $current] as $side => $publication) {
            foreach (
                ['course_id' => 'course_id', 'course_version_id' => 'course_version_id',
                'section_code' => 'code', 'term_code' => 'term_code', 'capacity' => 'capacity',
                'web_registration' => 'web_registration', 'fee_minor' => 'fee_minor',
                'currency' => 'currency', 'delivery_mode' => 'delivery_mode',
                'faculty_user_id' => 'faculty_user_id'] as $source => $field
            ) {
                if (
                    array_key_exists($field, $publication->definition->data)
                    && $publication->definition->data[$field] !== $this->facts[$side][$source]
                ) {
                    throw new InvalidArgumentException(trans('Offering review must match its retained publications.'));
                }
            }
        }
        $operational = array_fill_keys([...self::FIELDS, 'faculty_person_id'], true);
        $normalized = new PublishedSectionDefinition(
            $original->section,
            $original->publication,
            $original->position,
            new SectionDefinitionV1(array_diff_key($current->definition->data, $operational)
                + array_intersect_key($original->definition->data, $operational)),
            $current->classifications
        );
        if (!hash_equals($original->fingerprint(), $normalized->fingerprint())) {
            throw new InvalidArgumentException(trans(
                'Academic offering definitions changed. Review instructional dates, credit, classification '
                . 'and eligibility amendments separately with the registrar.'
            ));
        }
    }

    private function publication(mixed $value): PublishedSectionDefinition
    {
        $fields = ['section_id', 'version_id', 'version', 'definition', 'classifications'];
        if (
            !is_array($value) || count($value) !== (array_key_exists('classifications', $value) ? 5 : 4)
            || array_diff(array_keys($value), $fields) !== []
            || !is_string($value['section_id'] ?? null) || !is_string($value['version_id'] ?? null)
            || !is_int($value['version'] ?? null) || !is_array($value['definition'] ?? null)
            || (array_key_exists('classifications', $value) && !is_array($value['classifications']))
        ) {
            throw new InvalidArgumentException(trans('Retain complete verified offering publications.'));
        }
        return new PublishedSectionDefinition(
            new EntityId($value['section_id']),
            new EntityId($value['version_id']),
            $value['version'],
            new SectionDefinitionV1($value['definition']),
            isset($value['classifications']) ? SectionClassifications::fromArray($value['classifications']) : null
        );
    }

    public function currentPublication(): ?string
    {
        return $this->facts['publications']['current']['version_id'] ?? null;
    }

    public function references(?string $original, ?string $current, string $section, string $term): bool
    {
        return ($this->facts['publications']['original']['version_id'] ?? null) === $original
        && $this->currentPublication() === $current
        && (!isset($this->facts['publications'])
                || ($this->facts['publications']['original']['section_id'] === $section
                    && $this->facts['publications']['original']['definition']['term_id'] === $term));
    }

    public function verifyRetained(array $publications): void
    {
        foreach ($this->facts['publications'] ?? [] as $value) {
            $recorded = $this->publication($value);
            $actual = $publications[$recorded->section->value][$recorded->publication->value] ?? null;
            if ($actual === null || !hash_equals($recorded->fingerprint(), $actual->fingerprint())) {
                throw new CorruptHistoryException();
            }
        }
    }

    public function verifyOriginal(array $source): void
    {
        if (count($source) !== count($this->facts['original'])) {
            throw new CorruptHistoryException();
        }
        foreach ($this->facts['original'] as $field => $value) {
            if (!array_key_exists($field, $source) || $source[$field] !== $value) {
                throw new CorruptHistoryException();
            }
        }
    }

    /** Curated changes omit original/current faculty account identities. */
    public function summary(): array
    {
        $changes = [];
        if (
            isset($this->facts['publications'])
            && $this->facts['publications']['original']['version_id'] !== $this->currentPublication()
        ) {
            $changes[] = ['field' => 'publication', 'previous' => $this->facts['publications']['original']['version'],
                'current' => $this->facts['publications']['current']['version']];
        }
        foreach (self::FIELDS as $field) {
            $previous = $this->facts['original'][$field];
            $current = $this->facts['current'][$field];
            $personChanged = $field === 'faculty_user_id' && isset($this->facts['publications'])
            && $this->facts['publications']['original']['definition']['faculty_person_id']
            !== $this->facts['publications']['current']['definition']['faculty_person_id'];
            if ($previous === $current && !$personChanged) {
                continue;
            }
            $changes[] = ['field' => $field]
            + ($field === 'faculty_user_id' ? [] : ['previous' => $previous, 'current' => $current])
            + ($field === 'fee_minor' ? ['currency' => $this->facts['current']['currency']] : []);
        }
        return $changes;
    }
}
