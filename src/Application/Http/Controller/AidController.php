<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\AidService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AidController
{
    public function __construct(private AidService $service)
    {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, [
            "Cache-Control" => "private, no-store",
        ]);
    }
    public function funds(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->service->funds(
                new FormInput($request->getQueryParams())->optionalId("after"),
            ),
        );
    }
    public function fund(string $id): ResponseInterface
    {
        return $this->json($this->service->fund(new EntityId($id)));
    }
    public function chart(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->service->chart(
                $f->text("currency", 3),
                $f->optionalId("after"),
            ),
        );
    }
    public function reviewFund(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->service->reviewFund(
                $f->optionalId("id"),
                $f->integer("version"),
                [
                    "name" => $f->text("name"),
                    "currency" => $f->text("currency", 3),
                    "liability_id" => $f->id("liability_id")->value,
                    "verify_enrollment" => $f->boolean("verify_enrollment"),
                    "active" => $f->boolean("active"),
                ],
                $f->bodyText("reason"),
            ),
        );
    }
    public function packages(
        ServerRequest $request,
        string $account,
    ): ResponseInterface {
        return $this->json(
            $this->service->packages(
                new EntityId($account),
                after: new FormInput($request->getQueryParams())->optionalId(
                    "after",
                ),
            ),
        );
    }
    public function ownerPackages(
        ServerRequest $request,
        string $account,
    ): ResponseInterface {
        return $this->json(
            $this->service->packages(
                new EntityId($account),
                "owner",
                new FormInput($request->getQueryParams())->optionalId("after"),
            ),
        );
    }
    public function show(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id)));
    }
    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id), "owner"));
    }
    public function offer(
        ServerRequest $request,
        string $account,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $lines = [];
        foreach ($f->items("lines", 10) as $line) {
            $lines[] = [
                "fund_id" => $line->id("fund_id")->value,
                "minor" => $line->integer("minor"),
            ];
        }
        return $this->json(
            $this->service->reviewOffer(
                new EntityId($account),
                [
                    "title" => $f->text("title"),
                    "terms" => $f->bodyText("terms"),
                    "deadline" => $f->date("deadline")->format("Y-m-d"),
                    "available_on" => $f->date("available_on")->format("Y-m-d"),
                    "lines" => $lines,
                ],
                $f->bodyText("reason"),
            ),
        );
    }
    public function review(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->json(
            $this->service->reviewAction(
                new EntityId($id),
                $f->integer("version"),
                $f->text("action", 16),
                $f->bodyText("reason"),
                reference: $f->optionalText("reference", 120),
                eligible: $f->boolean("eligible"),
            ),
        );
    }
    public function ownerReview(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->json(
            $this->service->reviewAction(
                new EntityId($id),
                $f->integer("version"),
                $f->text("action", 16),
                "",
                "owner",
            ),
        );
    }
    public function publicationReceipt(ServerRequest $request): ResponseInterface
    {
        return $this->json(['receipt' => $this->service->publicationReceipt(
            FormInput::from($request)->id('operation_id')
        )]);
    }

    public function receipt(ServerRequest $request, string $account): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->json(['receipt' => $this->service->packageReceipt(
            new EntityId($account),
            $input->id('operation_id'),
            'staff',
            $input->optionalBoolean('compare') ?? false,
        )]);
    }

    public function ownerReceipt(ServerRequest $request, string $account): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->json(['receipt' => $this->service->packageReceipt(
            new EntityId($account),
            $input->id('operation_id'),
            'owner',
            $input->optionalBoolean('compare') ?? false,
        )]);
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->service->confirm(
                FormInput::from($request)->text("review_token", 131072),
            ),
        );
    }
    public function ownerConfirm(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->service->confirm(
                FormInput::from($request)->text("review_token", 131072),
                "owner",
            ),
        );
    }
}
