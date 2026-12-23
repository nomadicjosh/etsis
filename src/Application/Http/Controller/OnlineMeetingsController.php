<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\Http\Response\PrivateErrorResponse;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Scheduling\Command\ConfirmOnlineMeetingHostCommand;
use Domain\Scheduling\Command\ConfirmOnlineMeetingPolicyCommand;
use Domain\Scheduling\Command\ConfirmOnlineMeetingResolutionCommand;
use Domain\Scheduling\Command\SaveOnlineMeetingConnectionCommand;
use Domain\Scheduling\Exception\OnlineMeetingException;
use Domain\Scheduling\Query\OnlineMeetingConnectionAccessQuery;
use Domain\Scheduling\Query\OnlineMeetingConnectionsQuery;
use Domain\Scheduling\Query\OnlineMeetingHostsQuery;
use Domain\Scheduling\Query\OnlineMeetingJoinQuery;
use Domain\Scheduling\Query\OnlineMeetingLaunchQuery;
use Domain\Scheduling\Query\OnlineMeetingSectionQuery;
use Domain\Scheduling\Query\ReviewOnlineMeetingHostQuery;
use Domain\Scheduling\Query\ReviewOnlineMeetingPolicyQuery;
use Domain\Scheduling\Query\ReviewOnlineMeetingResolutionQuery;
use Domain\Scheduling\Query\SavedOnlineMeetingConnectionQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class OnlineMeetingsController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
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
        return $this->response(fn() => $this->queries->execute(new OnlineMeetingHostsQuery(new EntityId($id))));
    }
    public function reviewHost(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->response(
            fn() => $this->queries->execute(new ReviewOnlineMeetingHostQuery(
                new EntityId($id),
                $f->id("connection_id"),
                $f->integer("version"),
                $f->search("host", 191),
                $f->requiredBoolean("enabled"),
                $f->text("reason", 500),
            )),
        );
    }
    public function confirmHost(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->response(
            function () use ($request, $id): array {
                $this->commands->execute(new ConfirmOnlineMeetingHostCommand(
                    new EntityId($id),
                    FormInput::from($request)->text("review_token", 16384),
                ));
                return ["saved" => true];
            },
        );
    }
    public function connections(): ResponseInterface
    {
        return $this->response(fn() => $this->queries->execute(new OnlineMeetingConnectionsQuery()));
    }
    public function saveConnection(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->queries->execute(new OnlineMeetingConnectionAccessQuery());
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
            function () use ($f, $input): array {
                $operation = $f->id("operation_id");
                $this->commands->execute(new SaveOnlineMeetingConnectionCommand(
                $f->requiredNullableId("id"),
                $f->integer("version"),
                $operation,
                $f->text("provider", 12),
                $f->text("label", 80),
                $f->requiredBoolean("enabled"),
                $f->integer("join_before_minutes", 0, 120),
                $input,
                $f->text("reason", 500),
                ));
                return $this->queries->execute(new SavedOnlineMeetingConnectionQuery($operation));
            },
        );
    }
    public function section(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->response(
            fn() => $this->queries->execute(new OnlineMeetingSectionQuery(
                new EntityId($id),
                new FormInput($request->getQueryParams())->optionalId("after"),
            )),
        );
    }
    public function reviewPolicy(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->response(
            fn() => $this->queries->execute(new ReviewOnlineMeetingPolicyQuery(
                new EntityId($id),
                $f->integer("version"),
                $f->requiredBoolean("enabled"),
                $f->requiredNullableId("connection_id"),
                $f->text("reason", 500),
            )),
        );
    }
    public function confirmPolicy(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->response(
            function () use ($request, $id): array {
                $this->commands->execute(new ConfirmOnlineMeetingPolicyCommand(
                    new EntityId($id),
                    FormInput::from($request)->text("review_token", 16384),
                ));
                return ["saved" => true];
            },
        );
    }
    public function reviewResolution(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->response(
            fn() => $this->queries->execute(new ReviewOnlineMeetingResolutionQuery(
                new EntityId($id),
                $f->integer("version"),
                $f->text("action", 12),
                $f->search("reference", 1250),
                $f->requiredBoolean("attest"),
                $f->text("reason", 500),
            )),
        );
    }
    public function confirmResolution(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->response(
            function () use ($request, $id): array {
                $this->commands->execute(new ConfirmOnlineMeetingResolutionCommand(
                    new EntityId($id),
                    FormInput::from($request)->text("review_token", 16384),
                ));
                return ["saved" => true];
            },
        );
    }
    public function launch(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        try {
            return new RedirectResponse(
                $this->queries->execute(new OnlineMeetingLaunchQuery($f->id("term_id"), $f->id("occurrence_id"))),
                303,
                [
                    "Cache-Control" => "private, no-store",
                    "Referrer-Policy" => "no-referrer",
                ],
            );
        } catch (OnlineMeetingException) {
            return PrivateErrorResponse::make(
                $request,
                503,
                trans(
                    "The meeting is unavailable. Return to your timetable and contact your instructor.",
                ),
            );
        }
    }
    public function join(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->response(
            fn() => $this->queries->execute(new OnlineMeetingJoinQuery(
                $f->id("term_id"),
                $f->id("occurrence_id"),
            )),
        );
    }
}
