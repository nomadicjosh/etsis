<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Advising\Command\CloseAvailabilityCommand;
use Domain\Advising\Command\CloseAvailabilitySeriesCommand;
use Domain\Advising\Command\CreateAvailabilityCommand;
use Domain\Advising\Command\CreateAvailabilitySeriesCommand;
use Domain\Advising\Query\AvailabilityHostCandidatesQuery;
use Domain\Advising\Query\AvailabilityManagementQuery;
use Domain\Advising\Query\AvailabilitySeriesClosureReviewQuery;
use Domain\Advising\Query\AvailabilitySeriesListQuery;
use Domain\Advising\Query\AvailabilitySeriesQuery;
use Domain\Advising\Query\AvailabilitySeriesReviewQuery;
use Domain\Advising\Query\AvailabilityWindowsQuery;
use Domain\Advising\Query\ClosedAvailabilityQuery;
use Domain\Advising\Query\ClosedAvailabilitySeriesQuery;
use Domain\Advising\Query\CreatedAvailabilityQuery;
use Domain\Advising\Query\CreatedAvailabilitySeriesQuery;
use Domain\Advising\Query\OwnAvailabilityHostQuery;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class AdvisingAvailabilityController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function candidates(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(
            new AvailabilityHostCandidatesQuery($f->search('search'), $f->optionalId('after')),
        ));
    }
    public function staff(
        #[\SensitiveParameter] ServerRequest $request,
        string $host,
        string $action,
    ): ResponseInterface {
        return $this->dispatch($request, new EntityId($host), 'staff', $action);
    }
    public function mine(#[\SensitiveParameter] ServerRequest $request, string $action): ResponseInterface
    {
        if ($action === 'context') {
            return new JsonResponse(['can_manage' => $this->queries->execute(new AvailabilityManagementQuery())]);
        }
        return $this->dispatch($request, $this->queries->execute(new OwnAvailabilityHostQuery()), 'advisor', $action);
    }
    private function dispatch(
        #[\SensitiveParameter] ServerRequest $request,
        EntityId $host,
        string $channel,
        string $action,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(match ($action) {
            'list' => $this->queries->execute(
                new AvailabilityWindowsQuery($host, $channel, $f->boolean('finished'), $f->optionalId('after')),
            ),
            'create' => $this->write(
                CreateAvailabilityCommand::class,
                CreatedAvailabilityQuery::class,
                [$host, $channel, $f->id('window_id'), $f->text('start', 16), $f->text('end', 16),
                    $f->text('timezone', 80), $f->integer('slot_minutes'), $f->bodyText('message')],
            ),
            'close' => $this->write(
                CloseAvailabilityCommand::class,
                ClosedAvailabilityQuery::class,
                [$host, $channel, $f->id('window_id'), $f->integer('version'), $f->bodyText('message')],
            ),
            'series-list' => $this->queries->execute(
                new AvailabilitySeriesListQuery($host, $channel, $f->optionalId('after')),
            ),
            'series-view' => $this->queries->execute(
                new AvailabilitySeriesQuery($host, $channel, $f->id('series_id')),
            ),
            'review-series' => $this->queries->execute(new AvailabilitySeriesReviewQuery(
                $host,
                $channel,
                $this->pattern($f),
                $f->integer('slot_minutes'),
                $f->bodyText('message'),
            )),
            'create-series' => $this->write(
                CreateAvailabilitySeriesCommand::class,
                CreatedAvailabilitySeriesQuery::class,
                [$host, $channel, $f->id('series_id'), $this->pattern($f), $f->integer('slot_minutes'),
                    $f->bodyText('message'), $f->requiredValues('window_ids', 20), $f->text('revision', 64),
                    $f->text('review_token', 8192)],
            ),
            'review-series-close' => $this->queries->execute(new AvailabilitySeriesClosureReviewQuery(
                $host,
                $channel,
                $f->id('series_id'),
                $f->bodyText('message'),
            )),
            'close-series' => $this->write(
                CloseAvailabilitySeriesCommand::class,
                ClosedAvailabilitySeriesQuery::class,
                [$host, $channel, $f->id('series_id'), $f->integer('version'), $f->requiredValues('window_ids', 20),
                    $f->bodyText('message'), $f->text('revision', 64), $f->text('review_token', 8192)],
            ),
            default => throw new RecordNotFoundException(trans('Availability action not found.')),
        });
    }

    /**
     * Send a write, then read back the result it recorded under the write's own checks.
     *
     * @param class-string $command
     * @param class-string $query
     * @param list<mixed> $arguments
     */
    private function write(string $command, string $query, #[\SensitiveParameter] array $arguments): mixed
    {
        $this->commands->execute(new $command(...$arguments));
        return $this->queries->execute(new $query(...$arguments));
    }

    /** @return array<string, mixed> */
    private function pattern(FormInput $f): array
    {
        return ['from' => $f->text('from', 10), 'through' => $f->text('through', 10),
            'start_time' => $f->text('start_time', 5), 'end_time' => $f->text('end_time', 5),
            'weekdays' => $f->requiredValues('weekdays', 7), 'interval_weeks' => $f->integer('interval_weeks', 1, 12),
            'excluded_dates' => $f->requiredValues('excluded_dates', 100), 'timezone' => $f->text('timezone', 80)];
    }
}
