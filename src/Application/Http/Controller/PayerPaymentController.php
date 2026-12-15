<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Payments\Service\PayerLinkService;
use Domain\Payments\Service\PayerSessionService;
use Domain\Payments\Service\PaymentReceiptService;
use Domain\Payments\ValueObject\ReceiptChoice;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\HtmlResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use Qubus\View\Native\NativeLoader;

final readonly class PayerPaymentController
{
    public const string COOKIE = "__Secure-etsis_payer";
    public function __construct(
        private PayerLinkService $links,
        private PayerSessionService $sessions,
        private PaymentReceiptService $receipts,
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
                PayerSessionService::LIFETIME .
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
        return $this->json($this->links->view(new EntityId($id)));
    }
    public function reviewLink(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $action = $f->text("action", 16);
        if ($action === "regenerate" && !$f->boolean("consent")) {
            throw new \InvalidArgumentException(
                "Confirm sharing this term account before creating a payer link.",
            );
        }
        return $this->json(
            $this->links->review(
                new EntityId($id),
                $f->integer("version"),
                $action,
            ),
        );
    }
    public function confirmLink(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->links->confirm(
                FormInput::from($request)->text("review_token", 65536),
            ),
        );
    }
    public function exchange(ServerRequest $request): ResponseInterface
    {
        return $this->session(
            $this->sessions->exchange(
                FormInput::from($request)->text("token", 80),
            ),
        );
    }
    public function state(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->sessions->state($this->cookie($request)));
    }
    public function checkout(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        if ($f->boolean("resume")) {
            return $this->json([
                "url" => $this->sessions->resume($this->cookie($request)),
            ]);
        }
        return $this->json([
            "url" => $this->sessions->checkout(
                $this->cookie($request),
                $f->integer("amount_minor"),
                new ReceiptChoice(
                    $f->boolean("email_student"),
                    $f->boolean("email_payer"),
                    $f->boolean("email_payer")
                        ? $f->text("payer_email", 254)
                        : null,
                ),
                $f->optionalText('collection', 8),
            ),
        ]);
    }
    public function next(ServerRequest $request): ResponseInterface
    {
        return $this->session($this->sessions->next($this->cookie($request)));
    }
    public function verify(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->sessions->verify($this->cookie($request)));
    }
    public function reviewResend(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->json(
            $this->receipts->reviewResend(
                new EntityId($id),
                $f->integer("version"),
                $f->bodyText("reason"),
            ),
        );
    }
    public function resendStatus(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->receipts->resendStatus(FormInput::from($request)->text('review_token', 65536)),
        );
    }

    public function confirmResend(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->receipts->confirmResend(
                FormInput::from($request)->text("review_token", 65536),
            ),
        );
    }
}
