<?php

declare(strict_types=1);

namespace Infrastructure\Aid;

use Domain\Aid\Service\IsirInbox;
use Domain\Aid\ValueObject\AwardYear;
use Domain\Aid\ValueObject\IsirSchema;
use Qubus\Config\ConfigContainer;

/** Bounded private intake using a reviewed layout for the explicitly selected award year. */
final readonly class FixedWidthIsirInbox implements IsirInbox
{
    public function __construct(private ConfigContainer $config)
    {
    }

    public function admit(#[\SensitiveParameter] array $source): void
    {
        $this->authorize();
        IsirSchema::source($source);
        IsirLayouts::forYear(new AwardYear($source['year']));
        if ($source['school_code'] !== $this->config->getConfigKey('isir.school_code')) {
            throw new \RuntimeException('The institutional ISIR intake policy changed.');
        }
    }

    public function authorize(): void
    {
        if ($this->config->getConfigKey('isir.enabled') !== true) {
            throw new \RuntimeException('Institutional ISIR intake is disabled.');
        }
    }

    public function extract(
        #[\SensitiveParameter] string $file,
        #[\SensitiveParameter] string $reference,
        int $awardYear
    ): array {
        $this->authorize();
        $layout = IsirLayouts::forYear(new AwardYear($awardYear));
        IsirSchema::text($reference, 100);
        $root = $this->config->getConfigKey('isir.inbox');
        $school = $this->config->getConfigKey('isir.school_code');
        $public = realpath(dirname(__DIR__, 3) . '/public');
        if (
            $this->config->getConfigKey('isir.enabled') !== true || !is_string($root) ||
            !is_string($school) || preg_match('/^[0BEG][0-9]{5}$/D', $school) !== 1 ||
            !is_dir($root) || is_link($root) || realpath($root) !== $root ||
            ((fileperms($root) & 077) !== 0) || !str_starts_with($file, $root . '/') ||
            realpath($file) !== $file || is_link($file) || !is_file($file) ||
            ($public !== false && str_starts_with($file, $public . '/')) ||
            ((fileperms($file) & 077) !== 0)
        ) {
            throw new \RuntimeException('The approved private ISIR inbox is unavailable.');
        }
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('The private ISIR source could not be opened.');
        }
        try {
            if (!flock($handle, LOCK_SH | LOCK_NB)) {
                throw new \RuntimeException('The private ISIR source is busy.');
            }
            $before = @fstat($handle);
            $pathStat = @lstat($file);
            if (
                $before === false || $pathStat === false ||
                $before['ino'] !== $pathStat['ino'] || $before['dev'] !== $pathStat['dev'] ||
                $before['size'] < $layout['length'] ||
                $before['size'] > ($layout['length'] + 2) * 5000 || ($before['mode'] & 077) !== 0
            ) {
                throw new \RuntimeException('The private ISIR source exceeds intake bounds.');
            }
            $deadline = microtime(true) + 10;
            $rows = [];
            while (!feof($handle)) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Split the private ISIR source into smaller batches.');
                }
                $record = @fread($handle, $layout['length']);
                if ($record === false) {
                    throw new \RuntimeException('The private ISIR source could not be read.');
                }
                if ($record === '') {
                    break;
                }
                if (count($rows) >= 5000) {
                    throw new \RuntimeException('Split the private ISIR source into smaller batches.');
                }
                $rows[] = self::parse($record, $school, $reference, $layout);
                $separator = @fread($handle, 1);
                if ($separator === false) {
                    throw new \RuntimeException('The private ISIR source could not be read.');
                }
                if ($separator === "\r") {
                    if (@fread($handle, 1) !== "\n") {
                        throw new \RuntimeException('Invalid ISIR record separation.');
                    }
                } elseif ($separator !== '' && $separator !== "\n") {
                    fseek($handle, -1, SEEK_CUR);
                }
            }
            clearstatcache(true, $file);
            $after = @lstat($file);
            if ($after === false) {
                throw new \RuntimeException('The private ISIR source changed during extraction.');
            }
            foreach (['dev', 'ino', 'size', 'mtime', 'ctime', 'mode'] as $field) {
                if ($before[$field] !== $after[$field]) {
                    throw new \RuntimeException('The private ISIR source changed during extraction.');
                }
            }
            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private static function parse(
        #[\SensitiveParameter] string $raw,
        string $school,
        #[\SensitiveParameter] string $reference,
        array $layout,
    ): array {
        if (
            strlen($raw) !== $layout['length'] || $raw[0] !== $layout['indicator'] ||
            preg_match('/[^\x20-\x7E]/', $raw)
        ) {
            throw new \RuntimeException('The ISIR record does not match the selected award-year layout.');
        }
        $field = static fn(int $start, int $length): string => trim(substr($raw, $start - 1, $length));
        $value = static fn(string $name): string => $field(...$layout[$name]);
        $pell = array_map(static fn(array $position): string => $field($position[0], $position[1]), $layout['pell']);
        IsirSchema::pell($pell, $layout['year']);
        $schools = [];
        for ($i = 0; $i < 20; ++$i) {
            $schools[] = $field($layout['schools_start'] + $i * 6, 6);
        }
        if (!in_array($school, $schools, true)) {
            throw new \RuntimeException('The ISIR does not name the configured institution.');
        }
        $number = $value('number');
        $sai = $value('sai');
        $cFlag = $value('c_flag');
        if (
            preg_match('/^(?:0[1-9]|[1-9][0-9])$/D', $number) !== 1 ||
            ($sai !== '' && preg_match('/^-?[0-9]{1,6}$/D', $sai) !== 1) ||
            !in_array($cFlag, ['', 'Y'], true)
        ) {
            throw new \RuntimeException('Invalid ISIR transaction values.');
        }
        $date = static function (#[\SensitiveParameter] string $value): string {
            if (preg_match('/^[0-9]{8}$/D', $value) !== 1) {
                throw new \RuntimeException('Invalid ISIR source date.');
            }
            return substr($value, 0, 4) . '-' . substr($value, 4, 2) . '-' . substr($value, 6, 2);
        };
        $rejects = array_values(array_filter(
            array_map(
                trim(...),
                str_split(substr($raw, $layout['rejects'][0] - 1, $layout['rejects'][1]), 2),
            ),
            static fn(string $code): bool => $code !== ''
        ));
        $processed = $layout['processed_format'] === 'date'
        ? ['processed_on' => $date($value('processed'))]
        : self::processedTimestamp($value('processed'));
        $source = $processed + ['year' => $layout['year'], 'application_uuid' => strtolower($value('application_uuid')),
            'transaction_uuid' => strtolower($value('transaction_uuid')),
            'person_uuid' => strtolower($value('person_uuid')),
            'number' => (int) $number,
            'given_name' => $value('given_name'), 'family_name' => $value('family_name'),
            'birth_date' => $date($value('birth_date')),
            'sai' => $sai === '' ? null : (int) $sai, 'verification' => $value('verification'),
            'c_flag' => $cFlag === 'Y', 'rejects' => $rejects, 'status' => $value('status'),
            'school_code' => $school,
            'source_reference' => $reference];
        $source['pell'] = $pell;
        IsirSchema::source($source);
        return $source;
    }

    private static function processedTimestamp(string $value): array
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}) (CST|CDT)$/D', $value, $parts) !== 1) {
            throw new \RuntimeException('Invalid ISIR processing timestamp.');
        }
        $instant = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s O',
            $parts[1] . ($parts[2] === 'CST' ? ' -0600' : ' -0500'),
        );
        if (
            $instant === false ||
            $instant->setTimezone(new \DateTimeZone('America/Chicago'))->format('Y-m-d H:i:s T') !== $value
        ) {
            throw new \RuntimeException('Invalid ISIR processing timestamp.');
        }
        return ['processed_on' => substr($parts[1], 0, 10), 'processed_at' => $instant->format('Y-m-d\TH:i:sP')];
    }
}
