<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Command\RecordReceivedDirectoryPrivacyCommand;
use Domain\Person\Query\ReceivedDirectoryPrivacyContextQuery;
use Domain\Person\Query\ReceivedDirectoryPrivacyReceiptQuery;
use Domain\Person\Query\RecordedReceivedDirectoryPrivacyQuery;
use Domain\Person\Query\ReviewReceivedDirectoryPrivacyQuery;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ReceivedDirectoryPrivacyController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function context(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ReceivedDirectoryPrivacyContextQuery(new EntityId($id))));
    }

    public function decisionReceipt(string $id, string $reference): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new ReceivedDirectoryPrivacyReceiptQuery(new EntityId($id), new EntityId($reference)),
        ));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new ReviewReceivedDirectoryPrivacyQuery(new EntityId($id), $this->input($request)),
        ));
    }

    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $student = new EntityId($id);
        $input = $this->input($request);
        $token = FormInput::from($request)->text('review_token', 8192);
        $this->commands->execute(new RecordReceivedDirectoryPrivacyCommand($student, $input, $token));
        return new JsonResponse($this->queries->execute(
            new RecordedReceivedDirectoryPrivacyQuery($student, $input, $token),
        ));
    }

    private function input(ServerRequest $request): ReceivedDirectoryPrivacyRequest
    {
        $f = FormInput::from($request);
        return new ReceivedDirectoryPrivacyRequest(
            $f->id('person_id'),
            $f->id('student_id'),
            $f->id('operation_id'),
            $f->integer('identity_version', 0, 2147483647),
            $f->integer('version', 0, 1999),
            $f->text('revision', 64),
            $f->text('action', 13),
            $f->requiredNullableDate('received_on')?->format('Y-m-d'),
            $f->requiredNullableId('target_operation_id'),
            $f->text('method', 30),
            $f->text('evidence_reference', 200),
            $f->text('policy_reference', 200),
            trim($f->bodyText('reason')),
            $f->requiredBoolean('verified'),
            $f->optionalId('legacy_restriction_id'),
            $f->has('legacy_restriction_revision') ? $f->text('legacy_restriction_revision', 64) : null,
        );
    }
}
