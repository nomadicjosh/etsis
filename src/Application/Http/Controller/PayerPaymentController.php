<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Payments\Command\ConfirmPayerLinkCommand;
use Domain\Payments\Command\RequestPayerVerificationCommand;
use Domain\Payments\Command\ResendPaymentReceiptCommand;
use Domain\Payments\Command\ResumePayerCheckoutCommand;
use Domain\Payments\Command\StartPayerCheckoutCommand;
use Domain\Payments\Query\NextPayerSessionGrantQuery;
use Domain\Payments\Query\PayerCheckoutQuery;
use Domain\Payments\Query\PayerLinkQuery;
use Domain\Payments\Query\PayerLinkReviewQuery;
use Domain\Payments\Query\PayerSessionGrantQuery;
use Domain\Payments\Query\PayerSessionStateQuery;
use Domain\Payments\Query\PaymentReceiptResendResultQuery;
use Domain\Payments\Query\PaymentReceiptResendReviewQuery;
use Domain\Payments\Query\PaymentReceiptResendStatusQuery;
use Domain\Payments\ValueObject\PayerSession;
use Domain\Payments\ValueObject\ReceiptChoice;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\HtmlResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use Qubus\View\Native\NativeLoader;

use function Codefy\Framework\Helpers\trans;

final readonly class PayerPaymentController
{
    public const string COOKIE = "__Secure-etsis_payer";
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, [
            "Cache-Control" => "private, no-store",
            "Referrer-Policy" => "no-referrer",
        ]);
    }
    private function cookie(ServerRequest $r): string
    {
        return $r->getCookieParams()[self::COOKIE] ?? "";
    }
    private function session(string $cookie): ResponseInterface
    {
        return $this->json(["ready" => true])->withHeader(
            "Set-Cookie",
            self::COOKIE .
                "=" .
                rawurlencode($cookie) .
                "; Path=/payer/; Max-Age=" .
                PayerSession::LIFETIME .
                "; Secure; HttpOnly; SameSite=Lax",
        );
    }
    public function page(): ResponseInterface
    {
        $loader = new NativeLoader([
            "framework" => dirname(__DIR__, 4) . "/resources/views",
        ]);
        return new HtmlResponse(
            $loader->render("framework::frontend/payer", []),
            200,
            [
                "Cache-Control" => "private, no-store",
                "Referrer-Policy" => "no-referrer",
                "Content-Security-Policy" =>
                    "frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
                "X-Frame-Options" => "DENY",
            ],
        );
    }
    public function viewLink(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new PayerLinkQuery(new EntityId($id))));
    }
    public function reviewLink(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $action = $f->text("action", 16);
        if ($action === "regenerate" && !$f->boolean("consent")) {
            throw new \InvalidArgumentException(
                trans("Confirm sharing this term account before creating a payer link."),
            );
        }
        return $this->json(
            $this->queries->execute(new PayerLinkReviewQuery(
                new EntityId($id),
                $f->integer("version"),
                $action,
            )),
        );
    }
    public function confirmLink(ServerRequest $request): ResponseInterface
    {
        // Recording the link either succeeds or throws; its result never varies.
        $this->commands->execute(
            new ConfirmPayerLinkCommand(FormInput::from($request)->text("review_token", 65536)),
        );
        return $this->json(["accepted" => true]);
    }
    public function exchange(ServerRequest $request): ResponseInterface
    {
        return $this->session(
            $this->queries->execute(new PayerSessionGrantQuery(
                FormInput::from($request)->text("token", 80),
            )),
        );
    }
    public function state(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->queries->execute(new PayerSessionStateQuery($this->cookie($request))));
    }
    public function checkout(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $cookie = $this->cookie($request);
        if ($f->boolean("resume")) {
            $this->commands->execute(new ResumePayerCheckoutCommand($cookie));
        } else {
            $this->commands->execute(new StartPayerCheckoutCommand(
                $cookie,
                $f->integer("amount_minor"),
                new ReceiptChoice(
                    $f->boolean("email_student"),
                    $f->boolean("email_payer"),
                    $f->boolean("email_payer")
                        ? $f->text("payer_email", 254)
                        : null,
                ),
                $f->optionalText('collection', 8),
            ));
        }
        return $this->json([
            "url" => $this->queries->execute(new PayerCheckoutQuery($cookie)),
        ]);
    }
    public function next(ServerRequest $request): ResponseInterface
    {
        return $this->session($this->queries->execute(new NextPayerSessionGrantQuery($this->cookie($request))));
    }
    public function verify(ServerRequest $request): ResponseInterface
    {
        // Queuing verification either succeeds or throws; its result never varies.
        $this->commands->execute(new RequestPayerVerificationCommand($this->cookie($request)));
        return $this->json(["status" => "queued"]);
    }
    public function reviewResend(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(new PaymentReceiptResendReviewQuery(
                new EntityId($id),
                $f->integer("version"),
                $f->bodyText("reason"),
            )),
        );
    }
    public function resendStatus(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->queries->execute(
                new PaymentReceiptResendStatusQuery(FormInput::from($request)->text('review_token', 65536)),
            ),
        );
    }

    public function confirmResend(ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text("review_token", 65536);
        $this->commands->execute(new ResendPaymentReceiptCommand($token));
        return $this->json($this->queries->execute(new PaymentReceiptResendResultQuery($token)));
    }
}
