<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Command\ConfirmPaymentPlanChangeCommand;
use Domain\Tuition\Command\SubmitPaymentPlanRequestCommand;
use Domain\Tuition\Query\PaymentPlanAssignmentQuery;
use Domain\Tuition\Query\PaymentPlanAssignmentReviewQuery;
use Domain\Tuition\Query\PaymentPlanCancelReviewQuery;
use Domain\Tuition\Query\PaymentPlanChangeResultQuery;
use Domain\Tuition\Query\PaymentPlanDeclineReviewQuery;
use Domain\Tuition\Query\PaymentPlanQuery;
use Domain\Tuition\Query\PaymentPlanQuoteQuery;
use Domain\Tuition\Query\PaymentPlanReceiptQuery;
use Domain\Tuition\Query\PaymentPlanRequestsQuery;
use Domain\Tuition\Query\PaymentPlanReviewQuery;
use Domain\Tuition\Query\PaymentPlanSettingReceiptQuery;
use Domain\Tuition\Query\PaymentPlanTemplateQuery;
use Domain\Tuition\Query\PaymentPlanTemplateReviewQuery;
use Domain\Tuition\Query\PaymentPlanTemplatesQuery;
use Domain\Tuition\ValueObject\PaymentPlanSchema;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PaymentPlanController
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
    public function templates(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->queries->execute(new PaymentPlanTemplatesQuery(
                new FormInput($request->getQueryParams())->optionalId("after"),
            )),
        );
    }
    public function template(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new PaymentPlanTemplateQuery(new EntityId($id))));
    }
    public function assignment(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new PaymentPlanAssignmentQuery(new EntityId($id))));
    }
    public function show(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new PaymentPlanQuery(new EntityId($id))));
    }
    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new PaymentPlanQuery(new EntityId($id), "owner")));
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return $this->json([
            'receipt' => $this->queries->execute(new PaymentPlanReceiptQuery(new EntityId($id), $operation, 'staff')),
        ]);
    }

    public function settingReceipt(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->json(['receipt' => $this->queries->execute(new PaymentPlanSettingReceiptQuery(
            $input->id('operation_id'),
            $input->optionalId('schedule_id')
        ))]);
    }

    public function ownerReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        $expected = $input->has('version') ? [
            'version' => $input->integer('version'),
            'installment_count' => $input->integer('installment_count', 1, 12),
            'first_due_on' => $input->text('first_due_on', 10),
            'note' => ($request->getParsedBody()['note'] ?? '') === '' ? '' : $input->bodyText('note'),
        ] : null;
        return $this->json([
            'receipt' => $this->queries->execute(
                new PaymentPlanReceiptQuery(new EntityId($id), $input->id('operation_id'), 'owner', $expected),
            ),
        ]);
    }

    public function quote(ServerRequest $request, string $id): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new PaymentPlanQuoteQuery(
                new EntityId($id),
                $f->text("selection", 16),
                $f->optionalId("template_id"),
            )),
        );
    }
    public function reviewTemplate(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $sources = [];
        $periods = [];
        foreach (PaymentPlanSchema::SOURCES as $key) {
            if ($f->boolean($key)) {
                $sources[] = $key;
            }
        }
        foreach ($f->items("periods", 12) as $p) {
            $periods[] = [
                "due_day" => $p->integer("due_day"),
                "basis_points" => $p->integer("basis_points"),
            ];
        }
        return $this->json(
            $this->queries->execute(new PaymentPlanTemplateReviewQuery(
                $f->optionalId("id"),
                $f->integer("version"),
                [
                    "name" => $f->text("name"),
                    "currency" => $f->text("currency", 3),
                    "sources" => $sources,
                    "periods" => $periods,
                ],
                $f->bodyText("reason"),
            )),
        );
    }
    public function reviewAssignment(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(new PaymentPlanAssignmentReviewQuery(
                $f->id("schedule_id"),
                $f->requiredNullableId("template_id"),
                $f->integer("version"),
                $f->bodyText("reason"),
            )),
        );
    }
    public function reviewPlan(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $rows = [];
        foreach ($f->items("installments", 12) as $r) {
            $rows[] = [
                "due_on" => $r->text("due_on", 10),
                "minor" => $r->integer("minor"),
            ];
        }
        return $this->json(
            $this->queries->execute(new PaymentPlanReviewQuery(
                new EntityId($id),
                $f->integer("version"),
                $f->text("selection", 16),
                $f->requiredNullableId("template_id"),
                $rows,
                $f->bodyText("reason"),
                $f->optionalId("request_id"),
            )),
        );
    }
    public function reviewCancel(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(new PaymentPlanCancelReviewQuery(
                new EntityId($id),
                $f->integer("version"),
                $f->bodyText("reason"),
            )),
        );
    }
    public function requests(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->queries->execute(new PaymentPlanRequestsQuery(
                new FormInput($request->getQueryParams())->optionalId("after"),
            )),
        );
    }
    public function submitRequest(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        // Submitting either succeeds or throws; its result never varies.
        $this->commands->execute(new SubmitPaymentPlanRequestCommand(
            new EntityId($id),
            $f->id("operation_id"),
            $f->integer("version"),
            $f->integer("installment_count"),
            $f->text("first_due_on", 10),
            ($request->getParsedBody()["note"] ?? "") === ""
                ? ""
                : $f->bodyText("note"),
        ));
        return $this->json(["status" => "submitted"]);
    }
    public function reviewDecline(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(new PaymentPlanDeclineReviewQuery(
                new EntityId($id),
                $f->id("request_id"),
                $f->integer("version"),
                $f->bodyText("reason"),
            )),
        );
    }
    public function confirm(ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text("review_token", 262144);
        $this->commands->execute(new ConfirmPaymentPlanChangeCommand($token));
        return $this->json($this->queries->execute(new PaymentPlanChangeResultQuery($token)));
    }
}
