<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Service\RefundService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class TuitionRefundController
{
    public function __construct(private RefundService $service)
    {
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
            $this->service->policies(
                new FormInput($request->getQueryParams())->optionalId("after"),
            ),
        );
    }
    public function policy(string $id): ResponseInterface
    {
        return $this->json($this->service->policy(new EntityId($id)));
    }
    public function settingReceipt(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->json(['receipt' => $this->service->settingReceipt(
            $input->id('operation_id'),
            $input->optionalText('scope', 16),
            $input->optionalId('scope_id'),
        )]);
    }
    public function assignment(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->service->assignment(
                $f->text("scope", 16),
                $f->id("scope_id"),
            ),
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
            $this->service->reviewPolicy(
                $f->optionalId("id"),
                $f->integer("version"),
                [
                    "name" => $f->text("name"),
                    "periods" => $periods,
                    "sources" => $sources,
                ],
                $f->bodyText("reason"),
            ),
        );
    }
    public function reviewAssignment(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->service->reviewAssignment(
                $f->text("scope", 16),
                $f->id("scope_id"),
                $f->text("mode", 16),
                $f->requiredNullableId("policy_id"),
                $f->integer("version"),
                $f->bodyText("reason"),
            ),
        );
    }
    public function cases(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->service->cases(
                $f->optionalId("after"),
                $f->optionalId("bill_id"),
            ),
        );
    }

    public function ownerCases(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->service->cases(
                $f->optionalId("after"),
                $f->id("bill_id"),
                "owner",
            ),
        );
    }
    public function staffCase(string $id): ResponseInterface
    {
        return $this->json($this->service->case(new EntityId($id)));
    }

    public function decisionReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $operation = FormInput::from($request)->id('operation_id');
        return $this->json(['receipt' => $this->service->decisionReceipt(new EntityId($id), $operation)]);
    }

    public function ownerCase(string $id): ResponseInterface
    {
        return $this->json($this->service->case(new EntityId($id), "owner"));
    }

    public function ownerWithdrawal(string $id): ResponseInterface
    {
        return $this->json($this->service->ownerWithdrawal(new EntityId($id)));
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
            $this->service->reviewCase(
                new EntityId($id),
                $f->integer("version"),
                $f->text("action", 16),
                $lines,
                $f->bodyText("reason"),
            ),
        );
    }
    public function confirm(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->service->confirm(
                FormInput::from($request)->text("review_token", 262144),
            ),
        );
    }
}
