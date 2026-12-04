<?php

declare(strict_types=1);

namespace Infrastructure\Documents;

use Domain\Shared\Exception\ValidationException;
use Domain\Transcript\Service\TranscriptLayoutCatalog;
use Domain\Transcript\ValueObject\TranscriptLayout;

use function Codefy\Framework\Helpers\trans_html;

/** Registered academic and CEU formats. Stored documents retain their actual rendered bytes. */
final readonly class RegisteredTranscriptLayouts implements TranscriptLayoutCatalog
{
    private const array LAYOUTS = [
        'ceu-letter' => ['CEU transcript · Letter', 'letter', 'continuing_education'],
        'ceu-a4' => ['CEU transcript · A4', 'a4', 'continuing_education'],
        'classic-letter' => ['Classic · Letter', 'letter'],
        'classic-a4' => ['Classic · A4', 'a4'],
        'modern-letter' => ['Modern · Letter', 'letter'],
        'modern-a4' => ['Modern · A4', 'a4'],
    ];

    public function __construct(
        private string $defaultCode = 'classic-letter',
        private ?\Domain\Transcript\Service\TranscriptDesignLedger $designs = null
    ) {
    }

    public function get(?string $code = null): TranscriptLayout
    {
        $code ??= $this->defaultCode;
        if (str_starts_with($code, 'institution-') && $this->designs !== null) {
            $row = $this->designs->records->byCode($code);
            $record = $row === null ? null : $this->designs->load(new \Domain\Shared\ValueObject\EntityId($row['id']));
            if ($record !== null && $record['definition']['active']) {
                return self::designed($record);
            }
        }
        $definition = self::LAYOUTS[$code] ?? throw new ValidationException([
            ['field' => 'layout_code', 'message' => 'Choose an available transcript layout.'],
        ]);
        $purpose = $definition[2] ?? 'academic';
        $file = $purpose === 'academic' ? 'transcript-document.phtml' : 'ceu-transcript-document.phtml';
        $template = hash_file('sha256', dirname(__DIR__, 3) . '/resources/views/backend/' . $file);
        $renderer = hash_file('sha256', __DIR__ . '/ProtectedTranscriptRenderer.php');
        if ($template === false || $renderer === false) {
            throw new \RuntimeException('Transcript layout resources are unavailable.');
        }
        return new TranscriptLayout($code, match ($code) {
            'ceu-letter' => trans_html('CEU transcript · Letter'),
            'ceu-a4' => trans_html('CEU transcript · A4'),
            default => $definition[0],
        }, $definition[1], hash(
            'sha256',
            json_encode([$code, $definition, $template, $renderer,
                ...$purpose === 'academic' ? self::gpaResources() : []], JSON_THROW_ON_ERROR)
        ), $purpose);
    }

    public static function designed(array $record): TranscriptLayout
    {
        $d = $record['definition'];
        $design = array_intersect_key($record, array_flip(['id', 'version', 'event_id', 'definition']));
        $template = hash_file(
            'sha256',
            dirname(__DIR__, 3) . '/resources/views/backend/designed-transcript-document.phtml'
        );
        $renderer = hash_file('sha256', __DIR__ . '/ProtectedTranscriptRenderer.php');
        if ($template === false || $renderer === false) {
            throw new \RuntimeException('Transcript layout resources are unavailable.');
        }
        return new TranscriptLayout($d['code'], $d['label'], $d['paper'], hash(
            'sha256',
            json_encode([$design, $template, $renderer,
                ...$d['purpose'] === 'academic' ? self::gpaResources() : []], JSON_THROW_ON_ERROR)
        ), $d['purpose'], $design);
    }

    private static function gpaResources(): array
    {
        $root = dirname(__DIR__, 3) . '/resources/views/shared/';
        $hashes = [];
        foreach (
            ['transcript-gpa-context.phtml', 'transcript-gpa-summary.phtml',
                'transcript-calculation-summary.phtml', 'transcript-calculation-labels.php',
                'transcript-pursuit-summary.phtml', 'transcript-pursuit-labels.php',
                'transcript-pursuit-work.phtml', 'transcript-standing-summary.phtml'] as $file
        ) {
            $hash = hash_file('sha256', $root . $file);
            if ($hash === false) {
                throw new \RuntimeException('Transcript layout resources are unavailable.');
            }
            $hashes[] = $hash;
        }
        return $hashes;
    }

    public function available(): array
    {
        $layouts = array_map($this->get(...), array_keys(self::LAYOUTS));
        if ($this->designs !== null) {
            $rows = $this->designs->records->active();
            if (count($rows) > 64) {
                throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
            }
            $budget = new \Domain\Shared\EventSourcing\HistoryReadBudget(
                maximumEvents: 6000,
                maximumBytes: 8388608,
                maximumMilliseconds: 3000
            );
            foreach ($rows as $row) {
                $record = $this->designs->load(new \Domain\Shared\ValueObject\EntityId($row['id']), $budget);
                $layouts[] = self::designed($record);
            }
        }
        return $layouts;
    }
}
