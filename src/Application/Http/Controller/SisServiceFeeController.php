<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\ServiceFee\Command\PrepareOwnServiceFeeCommand;
use Domain\ServiceFee\Command\PrepareServiceFeeCommand;
use Domain\ServiceFee\Command\RecordServiceFeeDecisionCommand;
use Domain\ServiceFee\Command\SaveServiceFeePolicyCommand;
use Domain\ServiceFee\Command\StartServiceFeeCheckoutCommand;
use Domain\ServiceFee\Query\ApplicationFeeClearanceQuery;
use Domain\ServiceFee\Query\OwnPreparedServiceFeeQuery;
use Domain\ServiceFee\Query\OwnServiceFeesQuery;
use Domain\ServiceFee\Query\OwnServiceFeeStatusQuery;
use Domain\ServiceFee\Query\PersonServiceFeeReceiptQuery;
use Domain\ServiceFee\Query\PreparedServiceFeeQuery;
use Domain\ServiceFee\Query\SavedServiceFeePolicyQuery;
use Domain\ServiceFee\Query\ServiceFeeCheckoutQuery;
use Domain\ServiceFee\Query\ServiceFeeDecisionReceiptQuery;
use Domain\ServiceFee\Query\ServiceFeePoliciesQuery;
use Domain\ServiceFee\Query\ServiceFeeQuery;
use Domain\ServiceFee\Query\ServiceFeeReceiptQuery;
use Domain\ServiceFee\Query\ServiceFeeReviewQuery;
use Domain\ServiceFee\Query\ServiceFeesQuery;
use Domain\ServiceFee\Query\ServiceFeeTimelineQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisServiceFeeController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }
    public function policies(): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new ServiceFeePoliciesQuery()),
            200,
            ['Cache-Control' => 'private, no-store'],
        );
    }
    public function policy(
        ServerRequest $request,
        string $purpose,
    ): ResponseInterface {
        $i = FormInput::from($request);
        $version = $i->integer("version");
        $this->commands->execute(new SaveServiceFeePolicyCommand(
            $purpose,
            $version,
            $i->integer("minor"),
            $i->text("currency", 3),
            $i->boolean("waivers"),
        ));
        return new JsonResponse(
            ['purpose' => $purpose] + $this->queries->execute(
                new SavedServiceFeePolicyQuery($purpose, $version + 1),
            ),
            200,
            ['Cache-Control' => 'private, no-store'],
        );
    }
    public function page(
        ServerRequest $request,
        string $person,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ServiceFeesQuery(
                new EntityId($person),
                $input->optionalId('after'),
                $input->optionalId('fee_id'),
            )),
        );
    }
    public function ownerPage(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new OwnServiceFeesQuery(
            $input->id('person_id'),
            $input->text('purpose', 20),
            $input->optionalId('after'),
            $input->optionalId('fee_id'),
        )));
    }

    public function prepare(
        ServerRequest $request,
        string $person,
    ): ResponseInterface {
        $i = FormInput::from($request);
        $person = new EntityId($person);
        $purpose = $i->text("purpose", 16);
        $target = $this->target($i, $purpose);
        $this->commands->execute(new PrepareServiceFeeCommand($person, $purpose, $target));
        return new JsonResponse(
            $this->queries->execute(new PreparedServiceFeeQuery($person, $purpose, $target)),
        );
    }

    public function applicationClearance(ServerRequest $request, string $person): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ApplicationFeeClearanceQuery(
            new EntityId($person),
            $input->id('fee_id'),
            $input->id('program_id'),
            $input->id('term_id'),
        )));
    }

    public function ownerPrepare(ServerRequest $request): ResponseInterface
    {
        $i = FormInput::from($request);
        $purpose = $i->text("purpose", 16);
        $person = $purpose === 'application' ? $i->id('person_id') : null;
        $target = $this->target($i, $purpose);
        $this->commands->execute(new PrepareOwnServiceFeeCommand($purpose, $target, $person));
        return new JsonResponse(
            $this->queries->execute(new OwnPreparedServiceFeeQuery($purpose, $target)),
        );
    }
    public function show(string $fee): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ServiceFeeQuery(new EntityId($fee))));
    }
    public function ownerShow(string $fee): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OwnServiceFeeStatusQuery(new EntityId($fee))));
    }
    public function checkout(ServerRequest $request, string $fee): ResponseInterface
    {
        $input = FormInput::from($request);
        $fee = new EntityId($fee);
        $this->commands->execute(new StartServiceFeeCheckoutCommand(
            $fee,
            $input->optionalText('collection', 8),
            $input->optionalInteger('policy_revision'),
        ));
        return new JsonResponse($this->queries->execute(new ServiceFeeCheckoutQuery($fee)));
    }
    public function history(
        ServerRequest $request,
        string $fee,
    ): ResponseInterface {
        return $this->timeline($request, $fee, "staff");
    }
    public function ownerHistory(
        ServerRequest $request,
        string $fee,
    ): ResponseInterface {
        return $this->timeline($request, $fee, "owner");
    }
    public function review(
        ServerRequest $request,
        string $fee,
    ): ResponseInterface {
        $i = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ServiceFeeReviewQuery(
                new EntityId($fee),
                $i->text("action", 12),
                $this->details($request),
                $i->bodyText("reason"),
            )),
        );
    }
    public function confirm(
        ServerRequest $request,
        string $fee,
    ): ResponseInterface {
        $i = FormInput::from($request);
        $fee = new EntityId($fee);
        $operation = $i->id("operation_id");
        $action = $i->text("action", 12);
        $this->commands->execute(new RecordServiceFeeDecisionCommand(
            $fee,
            $operation,
            $action,
            $this->details($request),
            $i->bodyText("reason"),
            $i->text("revision", 64),
            $i->bodyText("review_token"),
        ));
        return new JsonResponse([
            'fee_id' => $fee->value,
            'operation_id' => $operation->value,
            'action' => $action,
            'status' => 'recorded',
        ]);
    }

    public function findPersonReceipt(ServerRequest $request, string $person): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PersonServiceFeeReceiptQuery(
            new EntityId($person),
            FormInput::from($request)->id('operation_id'),
        )));
    }

    public function findReceipt(ServerRequest $request, string $fee): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ServiceFeeReceiptQuery(
            new EntityId($fee),
            FormInput::from($request)->id('operation_id'),
        )));
    }

    public function receipt(ServerRequest $request, string $fee): ResponseInterface
    {
        $i = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ServiceFeeDecisionReceiptQuery(
                new EntityId($fee),
                $i->id("operation_id"),
                $i->text("action", 12),
                $this->details($request),
                $i->bodyText("reason"),
                $i->text("revision", 64),
                $i->bodyText("review_token"),
            )),
        );
    }

    /** @return array<string,string> */
    private function target(FormInput $i, string $purpose): array
    {
        return $purpose === "application"
        ? [
                "program_id" => $i->id("program_id")->value,
                "term_id" => $i->id("term_id")->value,
            ]
        : ["student_id" => $i->id("student_id")->value];
    }
    private function timeline(
        ServerRequest $request,
        string $fee,
        string $channel,
    ): ResponseInterface {
        $i = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ServiceFeeTimelineQuery(
                new EntityId($fee),
                $channel,
                $i->optionalInteger("before") ?? 201,
                $i->optionalInteger("payment_version"),
                $i->optionalInteger("adjustment_version"),
            )),
        );
    }
    private function details(ServerRequest $request): array
    {
        $d = $request->getParsedBody()["details"] ?? null;
        if (!is_array($d)) {
            throw new \InvalidArgumentException(
                trans("Fee decision details are required."),
            );
        }
        return $d;
    }
}
