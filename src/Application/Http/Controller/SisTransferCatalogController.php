<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Command\EditTransferEquivalencyCommand;
use Domain\Transfer\Command\EditTransferLabelCommand;
use Domain\Transfer\Query\TransferCatalogChildrenQuery;
use Domain\Transfer\Query\TransferCatalogRecordQuery;
use Domain\Transfer\Query\TransferEquivalencyAwardsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisTransferCatalogController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function show(string $kind, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferCatalogRecordQuery($kind, new EntityId($id))));
    }

    public function edit(ServerRequest $request, string $kind, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        if ($kind === 'equivalencies') {
            $this->commands->execute(new EditTransferEquivalencyCommand(
                new EntityId($id),
                new DateRange($f->date('starts_on'), $f->optionalDate('ends_on')),
                $f->integer('minimum_grade_rank', 0, 10000),
                $f->integer('credits_milli', 1, 999999),
                $f->text('awarded_grade', 12),
                $f->text('revision', 64),
            ));
        } else {
            $this->commands->execute(new EditTransferLabelCommand(
                $kind,
                new EntityId($id),
                $f->text('code', 80),
                $f->text($kind === 'institutions' ? 'name' : 'title'),
                $f->text('revision', 64),
            ));
        }

        return new JsonResponse(['status' => 'saved']);
    }

    public function children(ServerRequest $request, string $kind, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferCatalogChildrenQuery(
            $kind,
            new EntityId($id),
            FormInput::from($request)->optionalId('after'),
        )));
    }

    public function awards(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferEquivalencyAwardsQuery(
            new EntityId($id),
            FormInput::from($request)->optionalId('after'),
        )));
    }
}
