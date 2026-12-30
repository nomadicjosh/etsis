<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Application;
use Codefy\Framework\Console\ConsoleCommand;
use Infrastructure\EventSourcing\SqlHistoryTriage;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/** Trusted deployment operators only: read-only incident triage across every event-backed area. */
final class TriageHistoryCommand extends ConsoleCommand
{
    protected string $name = 'sis:history:triage';
    protected string $description = 'Classify a protected history incident as healthy, isolated or shared, read-only.';
    protected array $options = [
        ['streams', null, 'required', 'Maximum streams checked in this batch (1-500).', '50'],
        ['events', null, 'required', 'Maximum events checked in this batch (1-20000).', '2000'],
        ['cursor', null, 'required', 'Protected continuation from an earlier triage batch.'],
        ['json', null, 'none', 'Emit machine-readable results, stream support references and the cursor.'],
    ];

    public function __construct(Application $codefy)
    {
        parent::__construct($codefy);
    }

    public function handle(): int
    {
        $json = $this->getOptions('json') === true;
        try {
            $streams = self::number($this->getOptions('streams') ?? '50', 500);
            $events = self::number($this->getOptions('events') ?? '2000', 20000);
            $cursor = $this->getOptions('cursor');
            if ($cursor !== null && (!is_string($cursor) || $cursor === '' || strlen($cursor) > 65536)) {
                throw new InvalidArgumentException();
            }
            $result = $this->codefy->make(SqlHistoryTriage::class)->triage($cursor, $streams, $events);
        } catch (InvalidArgumentException) {
            return $this->fail($json, 'invalid_input', 'Use --streams=1..500, --events=1..20000 and an optional '
                . 'triage cursor from an earlier batch.', self::INVALID);
        } catch (Throwable) {
            return $this->fail($json, 'unavailable', 'Triage is unavailable. Check database access and the key '
                . 'configuration privately; no records were changed.', self::FAILURE);
        }
        if ($json) {
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->terminalRaw('Read-only triage: ' . $result['streams_checked'] . ' streams checked; classification: '
                . $result['classification'] . '. No records were changed.');
            foreach ($result['domains'] as $area => $counts) {
                $failed = $counts['journal_integrity'] + $counts['key_unavailable'] + $counts['envelope_authentication'];
                $this->terminalRaw('  ' . $area . ': ' . $counts['streams'] . ' streams, ' . $counts['verified']
                    . ' verified, ' . $failed . ' failed'
                    . ($failed === 0 ? '' : ' (integrity ' . $counts['journal_integrity'] . ', key unavailable '
                    . $counts['key_unavailable'] . ', authentication ' . $counts['envelope_authentication'] . ')')
                    . ($counts['limited'] + $counts['changed'] === 0 ? '' : ', '
                    . ($counts['limited'] + $counts['changed']) . ' inconclusive') . '.');
            }
            foreach ($result['keys'] as $key) {
                $this->terminalRaw('  Key ' . $key['key_id'] . ': ' . $key['events'] . ' events, '
                    . ($key['available'] ? 'available' : 'NOT AVAILABLE') . '.');
            }
            if ($result['contained_streams'] > 0) {
                $this->terminalRaw('  Contained streams: ' . $result['contained_streams'] . '.');
            }
            $this->terminalRaw('Next step: ' . $result['next_step']);
            if ($result['failing_streams'] !== []) {
                $this->terminalRaw('Use --json for the failing stream support references.');
            }
            $this->terminalRaw('Triage checks stream chains and key availability. It does not check retry receipts '
                . 'or projections; use sis:history:verify for those.');
        }
        return match ($result['classification']) {
            'healthy_journal' => self::SUCCESS,
            'incomplete', 'limited' => 3,
            default => self::FAILURE,
        };
    }

    private static function number(mixed $value, int $maximum): int
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,4}$/D', $value) !== 1 || (int) $value > $maximum) {
            throw new InvalidArgumentException();
        }
        return (int) $value;
    }

    private function fail(bool $json, string $error, string $message, int $code): int
    {
        if ($json) {
            $this->output->writeln(json_encode(['status' => 'failed', 'error' => $error, 'message' => $message,
                'records_changed' => false], JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->terminalError($message);
        }
        return $code;
    }
}
