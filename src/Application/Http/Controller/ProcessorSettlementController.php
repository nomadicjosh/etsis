<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Payments\Command\ConfirmProcessorSettlementCommand;
use Domain\Payments\Query\ConfirmedProcessorSettlementQuery;
use Domain\Payments\Query\ProcessorConnectionsQuery;
use Domain\Payments\Query\ProcessorSettlementAccountsQuery;
use Domain\Payments\Query\ProcessorSettlementCorrectionReviewQuery;
use Domain\Payments\Query\ProcessorSettlementDirectoryQuery;
use Domain\Payments\Query\ProcessorSettlementInspectionQuery;
use Domain\Payments\Query\ProcessorSettlementJournalsQuery;
use Domain\Payments\Query\ProcessorSettlementQuery;
use Domain\Payments\Query\ProcessorSettlementReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ProcessorSettlementController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, [
            "Cache-Control" => "private, no-store",
        ]);
    }

    public function directory(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->queries->execute(
                new ProcessorSettlementDirectoryQuery(
                    new FormInput($request->getQueryParams())->optionalId("after"),
                ),
            ),
        );
    }

    public function connections(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->queries->execute(
                new ProcessorConnectionsQuery(
                    new FormInput($request->getQueryParams())->optionalId("after"),
                ),
            ),
        );
    }

    public function accounts(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(
                new ProcessorSettlementAccountsQuery(
                    $f->text("currency", 3),
                    $f->text("kind", 16),
                    $f->optionalId("after"),
                ),
            ),
        );
    }

    public function journals(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new ProcessorSettlementJournalsQuery($f->text('currency', 3), $f->optionalId('after')),
        ));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new ProcessorSettlementQuery(new EntityId($id))));
    }

    public function inspect(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(
                new ProcessorSettlementInspectionQuery(
                    $f->id("connection_id"),
                    $f->text("kind", 16),
                    $f->text("reference", 191),
                ),
            ),
        );
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $journal = $f->optionalId('existing_journal_id');
        $input = [
            'asset_id' => $f->optionalId('asset_id')?->value,
            'expense_id' => $f->optionalId('expense_id')?->value,
            'bank_id' => $f->optionalId('bank_id')?->value,
            'posted_on' => $f->date('posted_on')->format('Y-m-d'),
            'bank_reference' => $f->optionalText('bank_reference'),
            'unrecorded' => $f->boolean('unrecorded'),
            'existing_confirmed' => $journal !== null && $f->requiredBoolean('existing_confirmed'),
            'allocate' => $journal !== null && $f->boolean('allocate'),
        ];
        return $this->json($this->queries->execute(new ProcessorSettlementReviewQuery(
            $f->text('source_token', 32768),
            $input,
            $f->bodyText('reason'),
            $journal,
        )));
    }

    public function correction(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(
                new ProcessorSettlementCorrectionReviewQuery(
                    new EntityId($id),
                    $f->integer("version"),
                    $f->date("posted_on")->format("Y-m-d"),
                    $f->bodyText("reason"),
                ),
            ),
        );
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text("review_token", 32768);
        $this->commands->execute(new ConfirmProcessorSettlementCommand($token));
        return $this->json(
            $this->queries->execute(new ConfirmedProcessorSettlementQuery($token)),
        );
    }
}
