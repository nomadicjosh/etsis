<?php

declare(strict_types=1);

namespace Domain\Transcript\ValueObject;

use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Retained transcript kind and presentation choice; it supplies no release authority. */
final readonly class TranscriptLayout
{
    public function __construct(
        public string $code,
        public string $label,
        public string $paper,
        public string $revision,
        public string $purpose = 'academic',
        public ?array $design = null,
    ) {
        if ($design !== null) {
            \Domain\Finance\ValueObject\LedgerSchema::keys($design, ['id', 'version', 'event_id', 'definition']);
            new \Domain\Shared\ValueObject\EntityId($design['id']);
            new \Domain\Shared\ValueObject\EntityId($design['event_id']);
            TranscriptDesign::validate($design['definition']);
            $d = $design['definition'];
            if (
                !is_int($design['version']) || $design['version'] < 1 || $design['version'] > 64
                || $code !== $d['code'] || $label !== $d['label']
                || $paper !== $d['paper'] || $purpose !== $d['purpose']
            ) {
                throw new InvalidArgumentException(trans('Provide the exact retained transcript design.'));
            }
        }
        if (
            preg_match('/^[a-z][a-z0-9-]{1,39}$/D', $code) !== 1 ||
            trim($label) === '' || mb_strlen($label) > 80 || !mb_check_encoding($label, 'UTF-8') ||
            preg_match('/[\x00-\x1F\x7F]/', $label) || !in_array($paper, ['letter', 'a4'], true) ||
            preg_match('/^[a-f0-9]{64}$/D', $revision) !== 1 ||
            !in_array($purpose, ['academic', 'continuing_education'], true)
        ) {
            throw new InvalidArgumentException(trans('Use a registered transcript layout and paper size.'));
        }
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        $design = $data['design'] ?? null;
        unset($data['design']);
        if (
            count($data) !== (isset($data['purpose']) ? 5 : 4) ||
            array_diff(array_keys($data), ['code', 'label', 'paper', 'revision', 'purpose']) !== [] ||
            !array_all($data, static fn(mixed $value): bool => is_string($value))
        ) {
            throw new InvalidArgumentException(trans('Provide the complete retained transcript layout.'));
        }
        return new self(
            $data['code'],
            $data['label'],
            $data['paper'],
            $data['revision'],
            $data['purpose'] ?? 'academic',
            $design,
        );
    }

    /** @return array<string,mixed> */
    public function describe(): array
    {
        return ['code' => $this->code, 'label' => $this->label,
            'paper' => $this->paper, 'revision' => $this->revision] +
        ($this->purpose === 'academic' ? [] : ['purpose' => $this->purpose])
        + ($this->design === null ? [] : ['design' => $this->design]);
    }
}
