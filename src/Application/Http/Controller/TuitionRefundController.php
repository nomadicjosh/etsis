<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Command\ConfirmRefundReviewCommand;
use Domain\Tuition\Query\ConfirmedRefundReviewQuery;
use Domain\Tuition\Query\OwnerWithdrawalRefundQuery;
use Domain\Tuition\Query\RefundAssignmentQuery;
use Domain\Tuition\Query\RefundAssignmentReviewQuery;
use Domain\Tuition\Query\RefundCaseQuery;
use Domain\Tuition\Query\RefundCaseReviewQuery;
use Domain\Tuition\Query\RefundCasesQuery;
use Domain\Tuition\Query\RefundDecisionReceiptQuery;
use Domain\Tuition\Query\RefundPoliciesQuery;
use Domain\Tuition\Query\RefundPolicyQuery;
use Domain\Tuition\Query\RefundPolicyReviewQuery;
use Domain\Tuition\Query\RefundSettingReceiptQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class TuitionRefundController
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
    public function policies(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->queries->execute(new RefundPoliciesQuery(
                new FormInput($request->getQueryParams())->optionalId("after"),
            )),
        );
    }
    public function policy(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new RefundPolicyQuery(new EntityId($id))));
    }
    public function settingReceipt(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->json(['receipt' => $this->queries->execute(new RefundSettingReceiptQuery(
            $input->id('operation_id'),
            $input->optionalText('scope', 16),
            $input->optionalId('scope_id'),
        ))]);
    }
    public function assignment(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new RefundAssignmentQuery(
                $f->text("scope", 16),
                $f->id("scope_id"),
            )),
        );
    }
    public function reviewPolicy(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $periods = [];
        foreach ($f->items("periods", 12) as $p) {
            $periods[] = [
                "through_day" => $p->integer("through_day", -365, 3650),
                "basis_points" => $p->integer("basis_points", 0, 10000),
            ];
        }
        $sources = [];
        foreach (["term_tuition", "section_fee", "credit_fee", "term_fee"] as $key) {
            if ($f->boolean($key)) {
                $sources[] = $key;
            }
        }
        return $this->json(
            $this->queries->execute(new RefundPolicyReviewQuery(
                $f->optionalId("id"),
                $f->integer("version"),
                [
                    "name" => $f->text("name"),
                    "periods" => $periods,
                    "sources" => $sources,
                ],
                $f->bodyText("reason"),
            )),
        );
    }
    public function reviewAssignment(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(new RefundAssignmentReviewQuery(
                $f->text("scope", 16),
                $f->id("scope_id"),
                $f->text("mode", 16),
                $f->requiredNullableId("policy_id"),
                $f->integer("version"),
                $f->bodyText("reason"),
            )),
        );
    }
    public function cases(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new RefundCasesQuery(
                "staff",
                $f->optionalId("after"),
                $f->optionalId("bill_id"),
            )),
        );
    }

    public function ownerCases(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new RefundCasesQuery(
                "owner",
                $f->optionalId("after"),
                $f->id("bill_id"),
            )),
        );
    }
    public function staffCase(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new RefundCaseQuery(new EntityId($id), "staff")));
    }

    public function decisionReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return $this->json(['receipt' => $this->queries->execute(
            new RefundDecisionReceiptQuery(new EntityId($id), $operation),
        )]);
    }

    public function ownerCase(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new RefundCaseQuery(new EntityId($id), "owner")));
    }

    public function ownerWithdrawal(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new OwnerWithdrawalRefundQuery(new EntityId($id))));
    }

    public function reviewCase(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $lines = [];
        foreach ($f->items("lines", 100) as $l) {
            $lines[] = [
                "source_id" => $l->id("source_id")->value,
                "minor" => $l->integer("minor"),
            ];
        }
        return $this->json(
            $this->queries->execute(new RefundCaseReviewQuery(
                new EntityId($id),
                $f->integer("version"),
                $f->text("action", 16),
                $lines,
                $f->bodyText("reason"),
            )),
        );
    }
    public function confirm(ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text("review_token", 262144);
        $this->commands->execute(new ConfirmRefundReviewCommand($token));
        return $this->json($this->queries->execute(new ConfirmedRefundReviewQuery($token)));
    }
}
