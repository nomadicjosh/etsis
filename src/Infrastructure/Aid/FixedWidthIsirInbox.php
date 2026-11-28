<?php

declare(strict_types=1);

namespace Infrastructure\Aid;

use Domain\Aid\Service\IsirInbox;
use Domain\Aid\ValueObject\IsirSchema;
use Qubus\Config\ConfigContainer;

/** September 2026 Volume 4A, 2026–27 ISIR. Every retained field is explicitly selected. */
final readonly class FixedWidthIsirInbox implements IsirInbox
{
    public function __construct(private ConfigContainer $config)
    {
    }

    public function admit(array $source): void
    {
        $this->authorize();
        IsirSchema::source($source);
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

    public function extract(#[\SensitiveParameter] string $file, string $reference): array
    {
        $this->authorize();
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
                $before['size'] < 7944 || $before['size'] > 7946 * 5000 || ($before['mode'] & 077) !== 0
            ) {
                throw new \RuntimeException('The private ISIR source exceeds intake bounds.');
            }
            $deadline = microtime(true) + 10;
            $rows = [];
            while (!feof($handle)) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Split the private ISIR source into smaller batches.');
                }
                $record = @fread($handle, 7944);
                if ($record === false) {
                    throw new \RuntimeException('The private ISIR source could not be read.');
                }
                if ($record === '') {
                    break;
                }
                if (count($rows) >= 5000) {
                    throw new \RuntimeException('Split the private ISIR source into smaller batches.');
                }
                $rows[] = self::parse($record, $school, $reference);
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

    private static function parse(#[\SensitiveParameter] string $raw, string $school, string $reference): array
    {
        if (strlen($raw) !== 7944 || $raw[0] !== '7' || preg_match('/[^\x20-\x7E]/', $raw)) {
            throw new \RuntimeException('Use the supported 2026–27 ISIR record layout.');
        }
        $field = static fn(int $start, int $length): string => trim(substr($raw, $start - 1, $length));
        $schools = [];
        for ($i = 0; $i < 20; ++$i) {
            $schools[] = $field(875 + $i * 6, 6);
        }
        if (!in_array($school, $schools, true)) {
            throw new \RuntimeException('The ISIR does not name the configured institution.');
        }
        $number = $field(110, 2);
        $sai = $field(176, 6);
        $cFlag = $field(3954, 1);
        if (
            preg_match('/^(?:0[1-9]|[1-9][0-9])$/D', $number) !== 1 ||
            ($sai !== '' && preg_match('/^-?[0-9]{1,6}$/D', $sai) !== 1) ||
            !in_array($cFlag, ['', 'Y'], true)
        ) {
            throw new \RuntimeException('Invalid ISIR transaction values.');
        }
        $date = static function (string $value): string {
            if (preg_match('/^[0-9]{8}$/D', $value) !== 1) {
                throw new \RuntimeException('Invalid ISIR source date.');
            }
            return substr($value, 0, 4) . '-' . substr($value, 4, 2) . '-' . substr($value, 6, 2);
        };
        $rejects = array_values(array_filter(
            array_map(trim(...), str_split(substr($raw, 3957, 110), 2)),
            static fn(string $code): bool => $code !== ''
        ));
        $source = ['year' => 2026, 'application_uuid' => strtolower($field(2, 36)),
            'transaction_uuid' => strtolower($field(38, 36)), 'person_uuid' => strtolower($field(74, 36)),
            'number' => (int) $number, 'processed_on' => $date($field(133, 8)),
            'given_name' => $field(243, 35), 'family_name' => $field(293, 35), 'birth_date' => $date($field(338, 8)),
            'sai' => $sai === '' ? null : (int) $sai, 'verification' => $field(2810, 2),
            'c_flag' => $cFlag === 'Y', 'rejects' => $rejects, 'status' => $field(141, 30),
            'school_code' => $school,
            'source_reference' => $reference];
        IsirSchema::source($source);
        return $source;
    }
}
