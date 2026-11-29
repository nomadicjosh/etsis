<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Aid\Service\IsirPersonIndexRebuilder;
use Domain\Shared\ValueObject\EntityId;
use Symfony\Component\Console\Output\OutputInterface;

final class RebuildIsirPeopleCommand extends ConsoleCommand
{
    protected string $name = 'sis:isir:rebuild-people';
    protected string $description = 'Rebuild up to twenty ISIR person indexes from verified retained history.';
    protected array $options = [
        ['after', null, 'required', 'Resume after an application ULID returned by the previous batch.'],
        ['json', null, 'none', 'Emit fixed status, count and next reference only.'],
    ];

    public function handle(): int
    {
        try {
            $after = $this->getOptions('after');
            if ($after !== null && !is_string($after)) {
                throw new \InvalidArgumentException();
            }
            $cursor = $after === null ? null : new EntityId($after);
            $r = $this->codefy->make(IsirPersonIndexRebuilder::class)->rebuild($cursor);
        } catch (\InvalidArgumentException) {
            $r = ['status' => 'invalid_input'];
        } catch (\Throwable) {
            $r = ['status' => 'not_verified'];
        }
        if ($this->getOptions('json') === true) {
            $this->output->writeln(json_encode($r, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->terminalRaw(match ($r['status']) {
                'complete' => 'Verified person-index batch completed. Protected history was unchanged.',
                'more' => 'Verified batch completed. Run another batch with the returned --after reference.',
                'invalid_input' => 'Use an application ULID with --after, or omit it for the first batch.',
                default => 'Index repair was not verified. This batch was rolled back. ' .
                    'Check protected sources privately.',
            });
            if (isset($r['next_after'])) {
                $this->terminalRaw('Next --after reference: ' . $r['next_after']);
            }
        }
        return in_array($r['status'], ['complete', 'more'], true) ? self::SUCCESS : self::FAILURE;
    }
}
