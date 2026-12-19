<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Payments\ValueObject\ReceiptChoice;
use Domain\Portal\Command\ResumePortalCheckoutCommand;
use Domain\Portal\Command\StartPortalCheckoutCommand;
use Domain\Portal\Query\PortalCheckoutQuery;
use Domain\Portal\Query\PortalPaymentStatusQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PortalPaymentController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function status(ServerRequest $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        return new JsonResponse($this->queries->execute(new PortalPaymentStatusQuery(
            isset($query['account_id']) ? new EntityId($query['account_id']) : null,
        )));
    }

    public function checkout(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        $account = $input->id("account_id");
        if ($input->boolean("resume")) {
            $this->commands->execute(new ResumePortalCheckoutCommand($account));
            return new JsonResponse(["url" => $this->queries->execute(new PortalCheckoutQuery($account))]);
        }
        $payment = $input->id("payment_id");
        $this->commands->execute(new StartPortalCheckoutCommand(
            $payment,
            $account,
            $input->integer("amount_minor"),
            new ReceiptChoice(
                $input->boolean("email_student"),
                $input->boolean("email_payer"),
                $input->boolean("email_payer")
                    ? $input->text("payer_email", 254)
                    : null,
            ),
            $input->optionalText('collection', 8),
        ));
        return new JsonResponse(["url" => $this->queries->execute(new PortalCheckoutQuery($account, $payment))]);
    }
}
