<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\View\CampusRenderer;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Portal\Command\PublishProgramListingCommand;
use Domain\Portal\Query\ProgramListingChoicesQuery;
use Domain\Portal\Query\ProgramListingQuery;
use Domain\Portal\Query\ProgramListingReviewQuery;
use Domain\Portal\Query\ProgramListingsQuery;
use Domain\Portal\Query\ProgramListingStateQuery;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class ProgramDiscoveryController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CampusRenderer $renderer,
    ) {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $search = $f->search('q', 80);
        $after = $f->optionalId('after');
        return $this->renderer->render(
            'programs',
            trans('Explore academic programs'),
            $this->queries->execute(new ProgramListingsQuery($search, $after)) + [
                'search' => $search, 'after' => $after?->value, 'hasPrevious' => $after !== null,
            ]
        );
    }

    public function detail(ServerRequest $request, string $id): ResponseInterface
    {
        try {
            $program = $this->queries->execute(new ProgramListingQuery(new EntityId($id)));
        } catch (RecordNotFoundException) {
            return $this->renderer->render('not-found', trans('Program unavailable'))->withStatus(404);
        }
        $f = new FormInput($request->getQueryParams());
        $return = array_filter(
            ['q' => $f->search('q', 80), 'after' => $f->optionalId('after')?->value],
            static fn (?string $v): bool => $v !== null && $v !== ''
        );
        return $this->renderer->render('program', $program['title'], ['program' => $program,
            'backUrl' => '/portal/programs/' . ($return === [] ? '' : '?' . http_build_query($return))]);
    }

    public function current(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ProgramListingStateQuery(new EntityId($id))));
    }

    public function choices(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ProgramListingChoicesQuery(
            new EntityId($id),
            new FormInput($request->getQueryParams())->optionalId('after'),
        )));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ProgramListingReviewQuery(
            new EntityId($id),
            $f->requiredNullableId('catalog_id'),
            $f->requiredBoolean('visible'),
            $f->integer('version'),
        )));
    }

    public function commit(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $program = new EntityId($id);
        $this->commands->execute(new PublishProgramListingCommand(
            $program,
            $f->requiredNullableId('catalog_id'),
            $f->requiredBoolean('visible'),
            $f->integer('version'),
            $f->id('operation_id'),
            $f->text('revision', 64),
            $f->text('review_token', 8192),
        ));
        return new JsonResponse($this->queries->execute(new ProgramListingStateQuery($program)));
    }
}
