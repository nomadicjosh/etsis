<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\SaveTermCensusDateCommand;
use Domain\Student\Query\CensusTermsQuery;
use Domain\Student\Query\TermCensusQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Staff term census dates and recorded census enrollment. */
final readonly class TermCensusController
{
    private const array PRIVATE = ['Cache-Control' => 'private, no-store'];

    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function terms(ServerRequest $request): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new CensusTermsQuery(
            $query->optionalText('search', 22) ?? '',
            isset($request->getQueryParams()['offset']) ? $query->integer('offset', 0, 100000) : 0,
        )), 200, self::PRIVATE);
    }

    public function term(ServerRequest $request, string $term): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new TermCensusQuery(
            new EntityId($term),
            isset($request->getQueryParams()['offset']) ? $query->integer('offset', 0, 1000000) : 0,
        )), 200, self::PRIVATE);
    }

    public function save(ServerRequest $request, string $term): ResponseInterface
    {
        $input = FormInput::from($request);
        $this->commands->execute(new SaveTermCensusDateCommand(
            new EntityId($term),
            $input->optionalText('census_on', 10),
            $input->integer('version', 0, 2147483646),
        ));
        return $this->term($request->withQueryParams([]), $term);
    }
}
