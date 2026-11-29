<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Scheduling\Service\OnlineMeetingConnections;
use Domain\Scheduling\Service\OnlineMeetingException;
use Domain\Scheduling\Service\OnlineMeetingJoin;
use Domain\Scheduling\Service\OnlineMeetingPolicies;
use Domain\Scheduling\Service\OnlineMeetingReconciliation;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class OnlineMeetingsController
{
    public function __construct(
        private OnlineMeetingConnections $connections,
        private OnlineMeetingPolicies $policies,
        private OnlineMeetingReconciliation $reconciliation,
        private OnlineMeetingJoin $join,
        private \Domain\Scheduling\Service\OnlineMeetingHosts $hosts,
    ) {
    }
    private function response(callable $read): ResponseInterface
    {
        try {
            return new JsonResponse($read(), 200, [
                "Cache-Control" => "private, no-store",
            ]);
        } catch (OnlineMeetingException) {
            return new JsonResponse(
                [
                    "message" => trans(
                        "The provider could not verify this operation. Review the connection and meeting reference.",
                    ),
                ],
                503,
                ["Cache-Control" => "private, no-store"],
            );
        }
    }
    public function hosts(string $id): ResponseInterface
    {
        return $this->response(fn() => $this->hosts->view(new EntityId($id)));
    }
    public function reviewHost(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->response(
            fn() => $this->hosts->review(
                new EntityId($id),
                $f->id("connection_id"),
                $f->integer("version"),
                $f->search("host", 191),
                $f->requiredBoolean("enabled"),
                $f->text("reason", 500),
            ),
        );
    }
    public function confirmHost(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->response(
            fn() => $this->hosts->commit(
                new EntityId($id),
                FormInput::from($request)->text("review_token", 16384),
            ),
        );
    }
    public function connections(): ResponseInterface
    {
        return $this->response(fn() => $this->connections->listing());
    }
    public function saveConnection(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->connections->authorize();
        $body = $request->getParsedBody();
        $input = [];
        foreach (
            [
                "account_id",
                "client_id",
                "client_secret",
                "workspace_domain",
                "service_account_json",
                "server_url",
                "server_address",
                "shared_secret",
                "prepare_before_minutes",
            ] as $key
        ) {
            $value = $body[$key] ?? "";
            if (
                !is_string($value) ||
                strlen($value) > ($key === "service_account_json" ? 16384 : 512)
            ) {
                throw new InvalidArgumentException(
                    trans("Use bounded provider credentials."),
                );
            }
            if ($key === "prepare_before_minutes" && $value === "") {
                continue;
            }
            $input[$key] = $value;
        }
        return $this->response(
            fn() => $this->connections->save(
                $f->requiredNullableId("id"),
                $f->integer("version"),
                $f->id("operation_id"),
                $f->text("provider", 12),
                $f->text("label", 80),
                $f->requiredBoolean("enabled"),
                $f->integer("join_before_minutes", 0, 120),
                $input,
                $f->text("reason", 500),
            ),
        );
    }
    public function section(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->response(
            fn() => $this->policies->view(
                new EntityId($id),
                new FormInput($request->getQueryParams())->optionalId("after"),
            ),
        );
    }
    public function reviewPolicy(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->response(
            fn() => $this->policies->review(
                new EntityId($id),
                $f->integer("version"),
                $f->requiredBoolean("enabled"),
                $f->requiredNullableId("connection_id"),
                $f->text("reason", 500),
            ),
        );
    }
    public function confirmPolicy(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->response(
            fn() => $this->policies->commit(
                new EntityId($id),
                FormInput::from($request)->text("review_token", 16384),
            ),
        );
    }
    public function reviewResolution(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->response(
            fn() => $this->reconciliation->review(
                new EntityId($id),
                $f->integer("version"),
                $f->text("action", 12),
                $f->search("reference", 1250),
                $f->requiredBoolean("attest"),
                $f->text("reason", 500),
            ),
        );
    }
    public function confirmResolution(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->response(
            fn() => $this->reconciliation->commit(
                new EntityId($id),
                FormInput::from($request)->text("review_token", 16384),
            ),
        );
    }
    public function launch(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        try {
            return new \Laminas\Diactoros\Response\RedirectResponse(
                $this->join->launch($f->id("term_id"), $f->id("occurrence_id")),
                303,
                [
                    "Cache-Control" => "private, no-store",
                    "Referrer-Policy" => "no-referrer",
                ],
            );
        } catch (OnlineMeetingException) {
            return \Application\Http\Response\PrivateErrorResponse::make(
                $request,
                503,
                \Codefy\Framework\Helpers\trans(
                    "The meeting is unavailable. Return to your timetable and contact your instructor.",
                ),
            );
        }
    }
    public function join(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->response(
            fn() => $this->join->open(
                $f->id("term_id"),
                $f->id("occurrence_id"),
            ),
        );
    }
}
