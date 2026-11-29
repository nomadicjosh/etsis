<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Portal\Service\PortalPaymentService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PortalPaymentController
{
    public function __construct(private PortalPaymentService $payments)
    {
    }

    public function status(ServerRequest $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $pending = isset($query["account_id"])
        ? $this->payments->pending(
            new \Domain\Shared\ValueObject\EntityId($query["account_id"]),
        )
        : null;
        return new JsonResponse([
            "enabled" => $this->payments->enabled(),
            "pending" => $pending,
            'available_minor' => isset($query['account_id']) ? $this->payments->available(
                new \Domain\Shared\ValueObject\EntityId($query['account_id'])
            ) : null,
        ]);
    }

    public function checkout(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        if ($input->boolean("resume")) {
            return new JsonResponse([
                "url" => $this->payments->resume($input->id("account_id")),
            ]);
        }
        return new JsonResponse([
            "url" => $this->payments->checkout(
                $input->id("payment_id"),
                $input->id("account_id"),
                $input->integer("amount_minor"),
                new \Domain\Payments\ValueObject\ReceiptChoice(
                    $input->boolean("email_student"),
                    $input->boolean("email_payer"),
                    $input->boolean("email_payer")
                        ? $input->text("payer_email", 254)
                        : null,
                ),
            ),
        ]);
    }
}
