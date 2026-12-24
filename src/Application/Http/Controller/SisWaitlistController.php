<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\ChangeWaitlistPlaceCommand;
use Domain\Registration\Command\IssueWaitlistOffersCommand;
use Domain\Registration\Command\SetWaitlistPolicyCommand;
use Domain\Registration\Query\OwnWaitlistRequestQuery;
use Domain\Registration\Query\OwnWaitlistRequestsQuery;
use Domain\Registration\Query\WaitlistChangeConfirmationQuery;
use Domain\Registration\Query\WaitlistChangeReviewQuery;
use Domain\Registration\Query\WaitlistPlaceQuery;
use Domain\Registration\Query\WaitlistPolicyConfirmationQuery;
use Domain\Registration\Query\WaitlistPolicyQuery;
use Domain\Registration\Query\WaitlistPolicyReceiptQuery;
use Domain\Registration\Query\WaitlistPolicyReviewQuery;
use Domain\Registration\Query\WaitlistQueueQuery;
use Domain\Registration\Query\WaitlistRemovalReceiptQuery;
use Domain\Registration\Query\WaitlistRequestReceiptByReferenceQuery;
use Domain\Registration\Query\WaitlistRequestReceiptQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisWaitlistController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function policy(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WaitlistPolicyQuery(new EntityId($id))));
    }

    public function policyReceipt(string $section, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new WaitlistPolicyReceiptQuery(new EntityId($section), new EntityId($operation)),
        ));
    }

    public function reviewPolicy(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new WaitlistPolicyReviewQuery(
            new EntityId($id),
            $this->policyBody($request),
            $f->integer("version"),
            $f->bodyText("reason"),
        )));
    }

    public function confirmPolicy(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $section = new EntityId($id);
        $operation = $f->id("operation_id");
        $policy = $this->policyBody($request);
        $version = $f->integer("version");
        $reason = $f->bodyText("reason");
        $token = $f->text("review_token", 8192);
        $this->commands->execute(
            new SetWaitlistPolicyCommand($section, $operation, $policy, $version, $reason, $token),
        );
        return new JsonResponse($this->queries->execute(
            new WaitlistPolicyConfirmationQuery($section, $operation, $policy, $version, $reason, $token),
        ));
    }

    public function listing(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WaitlistQueueQuery(
            new EntityId($id),
            new FormInput($request->getQueryParams())->optionalInteger("after") ?? 0,
        )));
    }

    /** Issue due timed seat offers now, then read back the first queue page with its offer states. */
    public function issueOffers(string $id): ResponseInterface
    {
        $section = new EntityId($id);
        $this->commands->execute(new IssueWaitlistOffersCommand($section));
        return new JsonResponse($this->queries->execute(new WaitlistQueueQuery($section, 0)));
    }

    public function staffView(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WaitlistPlaceQuery(
            FormInput::from($request)->id("student_id"),
            new EntityId($id),
            true,
        )));
    }

    public function staffReview(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->review($request, $id, null);
    }

    public function staffConfirm(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->confirm($request, $id, null);
    }

    public function ownerView(string $student, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new WaitlistPlaceQuery(new EntityId($student), new EntityId($id), false),
        ));
    }

    public function staffRemovalReceipt(string $section, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new WaitlistRemovalReceiptQuery(new EntityId($section), new EntityId($id)),
        ));
    }

    public function ownerRequest(string $student, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new OwnWaitlistRequestQuery(new EntityId($student), new EntityId($id)),
        ));
    }

    public function ownerReview(
        ServerRequest $request,
        string $student,
        string $id,
    ): ResponseInterface {
        return $this->review($request, $id, $student);
    }

    public function ownerConfirm(
        ServerRequest $request,
        string $student,
        string $id,
    ): ResponseInterface {
        return $this->confirm($request, $id, $student);
    }

    public function ownerReceipt(string $student, string $section, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WaitlistRequestReceiptQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($id),
            false,
        )));
    }

    public function ownerReceiptByReference(string $student, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new WaitlistRequestReceiptByReferenceQuery(new EntityId($student), new EntityId($id), false),
            ),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function staffRequestReceipt(string $student, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new WaitlistRequestReceiptByReferenceQuery(new EntityId($student), new EntityId($id), true),
            ),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function mine(ServerRequest $request, string $student): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OwnWaitlistRequestsQuery(
            new EntityId($student),
            new FormInput($request->getQueryParams())->optionalId("after"),
        )));
    }

    private function review(
        ServerRequest $request,
        string $section,
        ?string $student,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new WaitlistChangeReviewQuery(
            $student === null ? $f->id("student_id") : new EntityId($student),
            new EntityId($section),
            $f->text("action", 12),
            $student === null,
            $f->requiredNullableId("entry_id"),
            $this->reason($request),
            $f->optionalInteger("credits_milli"),
        )));
    }

    private function confirm(
        ServerRequest $request,
        string $section,
        ?string $student,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $arguments = [
            $student === null ? $f->id("student_id") : new EntityId($student),
            new EntityId($section),
            $f->id("operation_id"),
            $f->text("action", 12),
            $student === null,
            $f->text("revision", 64),
            $f->text("review_token", 8192),
            $this->reason($request),
            $f->optionalInteger("credits_milli"),
        ];
        $this->commands->execute(new ChangeWaitlistPlaceCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new WaitlistChangeConfirmationQuery(...$arguments)));
    }

    private function reason(ServerRequest $request): ?string
    {
        $body = $request->getParsedBody();
        return is_array($body) && isset($body["reason"]) && $body["reason"] !== ""
        ? FormInput::from($request)->bodyText("reason")
        : null;
    }

    private function policyBody(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body["policy"] ?? null)) {
            throw new ValidationException([
                ["field" => "policy", "message" => trans('Provide this section\'s waitlist policy.')],
            ]);
        }
        return $body["policy"];
    }
}
