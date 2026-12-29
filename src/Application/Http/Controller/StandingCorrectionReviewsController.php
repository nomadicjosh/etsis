<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\ChangeStandingAfterCorrectionCommand;
use Domain\Student\Command\KeepStandingAfterCorrectionCommand;
use Domain\Student\Query\StandingCorrectionReviewQuery;
use Domain\Student\Query\StandingCorrectionReviewsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Staff reviews of decided standing after academic corrections. */
final readonly class StandingCorrectionReviewsController
{
    private const array PRIVATE = ['Cache-Control' => 'private, no-store'];

    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new StandingCorrectionReviewsQuery(
            $query->optionalText('status', 8) ?? 'open',
            isset($request->getQueryParams()['offset']) ? $query->integer('offset', 0, 1000000) : 0,
        )), 200, self::PRIVATE);
    }

    public function view(ServerRequest $request, string $review): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new StandingCorrectionReviewQuery(new EntityId($review))),
            200,
            self::PRIVATE,
        );
    }

    public function keep(ServerRequest $request, string $review): ResponseInterface
    {
        $input = FormInput::from($request);
        $this->commands->execute(new KeepStandingAfterCorrectionCommand(
            new EntityId($review),
            $input->integer('version', 1, 2147483646),
            $input->bodyText('reason'),
            $input->id('operation_id'),
        ));
        return $this->view($request, $review);
    }

    public function change(ServerRequest $request, string $review): ResponseInterface
    {
        $input = FormInput::from($request);
        $this->commands->execute(new ChangeStandingAfterCorrectionCommand(
            new EntityId($review),
            $input->integer('version', 1, 2147483646),
            $input->integer('standing_version', 0, 2147483646),
            $input->id('definition_id'),
            $input->bodyText('reason'),
            $input->id('operation_id'),
        ));
        return $this->view($request, $review);
    }
}
