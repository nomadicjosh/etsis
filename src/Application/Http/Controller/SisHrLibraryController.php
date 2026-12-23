<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\HumanResources\Command\SaveHrDefinitionCommand;
use Domain\HumanResources\Enum\HrLibraryKind;
use Domain\HumanResources\Query\HrDefinitionQuery;
use Domain\HumanResources\Query\HrDefinitionsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisHrLibraryController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function page(ServerRequest $request, string $kind): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new HrDefinitionsQuery(
            $this->kind($kind),
            $input->search(),
            $input->optionalId('after')
        )));
    }
    public function save(ServerRequest $request, string $kind): ResponseInterface
    {
        $f = FormInput::from($request);
        $category = $this->kind($kind);
        $id = $f->id('id');
        $code = $f->text('code', 40);
        $title = $f->text('title');
        $currency = strtoupper($f->text('currency', 3));
        $basis = $f->text('basis', 8);
        $command = $category === HrLibraryKind::PayGrades
        ? new SaveHrDefinitionCommand(
            kind: $category,
            id: $id,
            code: $code,
            title: $title,
            currency: $currency,
            basis: $basis,
            minimumMinor: $f->integer('minimum_minor'),
            maximumMinor: $f->integer('maximum_minor'),
            active: $f->requiredBoolean('active'),
            version: $f->optionalInteger('version')
        )
        : new SaveHrDefinitionCommand(
            kind: $category,
            id: $id,
            code: $code,
            title: $title,
            currency: $currency,
            basis: $basis,
            active: $f->requiredBoolean('active'),
            payGrade: $f->optionalId('pay_grade_id'),
            rateMinor: $f->optionalInteger('rate_minor'),
            weeklyMinutes: $f->optionalInteger('weekly_minutes'),
            version: $f->optionalInteger('version')
        );
        $this->commands->execute($command);
        return new JsonResponse($this->queries->execute(new HrDefinitionQuery($category, $id)));
    }
    public function get(string $kind, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new HrDefinitionQuery($this->kind($kind), new EntityId($id))));
    }
    private function kind(string $kind): HrLibraryKind
    {
        return HrLibraryKind::tryFrom($kind) ?? throw new InvalidArgumentException('Choose an HR setup category.');
    }
}
