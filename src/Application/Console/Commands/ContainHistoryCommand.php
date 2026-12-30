<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Application;
use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\SqlStreamContainment;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Trusted deployment operators only: contain one damaged stream (or one stream type) without maintenance mode or a
 * reinstall. New writes to it wait; reads and every other record keep working. History is never changed.
 */
final class ContainHistoryCommand extends ConsoleCommand
{
    protected string $name = 'sis:history:contain';
    protected string $description = 'Contain or release protected streams during an incident.';
    protected array $options = [
        ['stream-reference', null, 'required', 'Stream support reference from sis:history:triage or verify.'],
        ['stream-type', null, 'required', 'Contain every stream of one recorded type (up to 500).'],
        ['reason', null, 'required', 'Why, for the containment record (5-500 characters).'],
        ['release', null, 'none', 'Release the stream after it verifies again.'],
        ['after-restore', null, 'none', 'With --release: accept a limited or changed check after an approved restore.'],
        ['list', null, 'none', 'List contained streams.'],
        ['json', null, 'none', 'Emit machine-readable results.'],
    ];

    public function __construct(Application $codefy)
    {
        parent::__construct($codefy);
    }

    public function handle(): int
    {
        $json = $this->getOptions('json') === true;
        $stream = $this->getOptions('stream-reference');
        $type = $this->getOptions('stream-type');
        $reason = $this->getOptions('reason');
        $release = $this->getOptions('release') === true;
        $afterRestore = $this->getOptions('after-restore') === true;
        $list = $this->getOptions('list') === true;
        try {
            $containment = $this->codefy->make(SqlStreamContainment::class);
            if ($list) {
                if ($stream !== null || $type !== null || $release || $afterRestore) {
                    throw new InvalidArgumentException();
                }
                $rows = $containment->list(500);
                return $this->emit($json, ['status' => 'listed', 'contained' => $rows], count($rows)
                    . ' contained streams.', self::SUCCESS, $rows);
            }
            if (!is_string($reason) || ($stream === null) === ($type === null) || ($afterRestore && !$release)) {
                throw new InvalidArgumentException();
            }
            $operator = (string) (getenv('USER') ?: (function_exists('posix_geteuid') ? posix_geteuid() : 'operator'));
            if ($type !== null) {
                if ($release || !is_string($type)) {
                    throw new InvalidArgumentException();
                }
                $result = $containment->containType($type, $reason, $operator);
                return $this->emit($json, $result + ['records_changed' => false], match ($result['status']) {
                    'contained' => $result['contained'] . ' streams contained; ' . $result['already']
                        . ' were already contained.',
                    'too_many_use_maintenance' => 'More than ' . SqlStreamContainment::DOMAIN_LIMIT
                        . ' streams have this type. Use maintenance mode instead.',
                    default => 'No streams have this recorded type.',
                }, $result['status'] === 'contained' ? self::SUCCESS : self::FAILURE);
            }
            if (!is_string($stream)) {
                throw new InvalidArgumentException();
            }
            $reference = new EntityId($stream);
            if ($release) {
                $result = $containment->release($reference, $reason, $operator, $afterRestore);
                return $this->emit($json, $result + ['records_changed' => false], match ($result['status']) {
                    'released' => 'Stream released; new writes are accepted again.',
                    'still_failing' => 'The stream still does not verify (' . $result['check']
                        . '). It stays contained.',
                    default => 'This stream is not contained.',
                }, $result['status'] === 'released' ? self::SUCCESS : self::FAILURE);
            }
            $result = $containment->contain($reference, $reason, $operator);
            return $this->emit($json, $result + ['records_changed' => false], match ($result['status']) {
                'contained' => 'Stream contained. New writes to it wait; everything else keeps working.',
                'already_contained' => 'This stream is already contained.',
                default => 'No stream has this support reference.',
            }, in_array($result['status'], ['contained', 'already_contained'], true) ? self::SUCCESS : self::FAILURE);
        } catch (InvalidArgumentException) {
            return $this->emit($json, ['status' => 'failed', 'error' => 'invalid_input'], 'Use --stream-reference=ULID '
                . 'or --stream-type=TYPE with --reason, add --release (and optionally --after-restore) to release, '
                . 'or use --list.', self::INVALID);
        } catch (Throwable) {
            return $this->emit($json, ['status' => 'failed', 'error' => 'unavailable'], 'Containment is unavailable. '
                . 'Check database access privately; no records were changed.', self::FAILURE);
        }
    }

    private function emit(bool $json, array $result, string $message, int $code, array $rows = []): int
    {
        if ($json) {
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
            return $code;
        }
        $code === self::SUCCESS ? $this->terminalRaw($message) : $this->terminalError($message);
        foreach ($rows as $row) {
            $this->terminalRaw('  ' . $row['stream_reference'] . ' ' . $row['stream_type'] . ' since '
                . gmdate('Y-m-d H:i', $row['contained_at']) . ' UTC');
        }
        return $code;
    }
}
