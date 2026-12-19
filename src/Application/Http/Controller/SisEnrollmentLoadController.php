<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\PublishEnrollmentLoadPolicyCommand;
use Domain\Student\Command\RecordLoadDeterminationCommand;
use Domain\Student\Query\EnrollmentLoadPolicyChoicesQuery;
use Domain\Student\Query\EnrollmentLoadPolicyHistoryQuery;
use Domain\Student\Query\EnrollmentLoadPolicyPublicationQuery;
use Domain\Student\Query\EnrollmentLoadPolicyQuery;
use Domain\Student\Query\EnrollmentLoadPolicyReceiptQuery;
use Domain\Student\Query\EnrollmentLoadPolicyReviewQuery;
use Domain\Student\Query\EnrollmentLoadProgramsQuery;
use Domain\Student\Query\EnrollmentLoadQuery;
use Domain\Student\Query\EnrollmentLoadTermsQuery;
use Domain\Student\Query\LoadDeterminationQuery;
use Domain\Student\Query\LoadDeterminationReceiptQuery;
use Domain\Student\Query\LoadDeterminationReviewQuery;
use Domain\Student\Query\LoadDeterminationsQuery;
use Domain\Student\Query\RecordedLoadDeterminationQuery;
use Domain\Student\ValueObject\EnrollmentLoadPolicySelection;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisEnrollmentLoadController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new EnrollmentLoadPolicyQuery(FormInput::from($request)->requiredNullableId("program_id")),
            ),
        );
    }

    public function programs(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new EnrollmentLoadProgramsQuery($f->search("search", 80), $f->optionalId("after"))),
        );
    }

    public function history(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new EnrollmentLoadPolicyHistoryQuery(
            $f->requiredNullableId("program_id"),
            $f->optionalText("cursor", 8192),
        )));
    }

    public function publicationReceipt(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new EnrollmentLoadPolicyReceiptQuery(
            $form->requiredNullableId('program_id'),
            $form->id('operation_id'),
        )));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new EnrollmentLoadPolicyReviewQuery(
            $f->requiredNullableId("program_id"),
            $this->definition($request),
            $f->text("revision", 64),
            $f->bodyText("reason"),
        )));
    }

    public function publish(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $program = $f->requiredNullableId("program_id");
        $operation = $f->id("operation_id");
        $definition = $this->definition($request);
        $revision = $f->text("revision", 64);
        $reason = $f->bodyText("reason");
        $token = $f->bodyText("review_token");
        $this->commands->execute(
            new PublishEnrollmentLoadPolicyCommand($program, $operation, $definition, $revision, $reason, $token),
        );
        return new JsonResponse($this->queries->execute(
            new EnrollmentLoadPolicyPublicationQuery($program, $operation, $definition, $revision, $reason, $token),
        ));
    }

    /** @return array<mixed>|null */
    private function definition(#[\SensitiveParameter] ServerRequest $request): ?array
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) ||
            !array_key_exists("definition", $body) ||
            ($body["definition"] !== null && !is_array($body["definition"]))
        ) {
            throw new ValidationException([
                [
                    "field" => "definition",
                    "message" => trans(
                        "Provide credit bands, or explicitly choose inheritance or no classification.",
                    ),
                ],
            ]);
        }
        return $body["definition"];
    }

    public function staffTerms(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->terms($request, $student, $pursuit, 'staff');
    }

    public function staffLoad(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->load($request, $student, $pursuit, 'staff');
    }

    public function ownerTerms(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->terms($request, $student, $pursuit, 'owner');
    }

    public function ownerLoad(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->load($request, $student, $pursuit, 'owner');
    }

    public function advisorTerms(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->terms($request, $student, $pursuit, 'advisor');
    }

    public function advisorLoad(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->load($request, $student, $pursuit, 'advisor');
    }

    private function terms(ServerRequest $request, string $student, string $pursuit, string $channel): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new EnrollmentLoadTermsQuery(
            new EntityId($student),
            new EntityId($pursuit),
            $channel,
            $f->search('search', 80),
            $f->boolean('for_records'),
            $f->optionalId('after'),
        )));
    }

    private function load(ServerRequest $request, string $student, string $pursuit, string $channel): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new EnrollmentLoadQuery(
            new EntityId($student),
            new EntityId($pursuit),
            FormInput::from($request)->id("term_id"),
            $channel,
        )));
    }

    public function recordReview(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new LoadDeterminationReviewQuery(
            new EntityId($student),
            new EntityId($pursuit),
            $f->id('term_id'),
            $f->bodyText('reason'),
            $this->selection($request),
        )));
    }

    public function recordConfirm(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $arguments = [
            new EntityId($student),
            new EntityId($pursuit),
            $f->id('term_id'),
            $f->id('operation_id'),
            $f->text('revision', 64),
            $f->bodyText('reason'),
            $f->bodyText('review_token'),
            $this->selection($request),
        ];
        $this->commands->execute(new RecordLoadDeterminationCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new RecordedLoadDeterminationQuery(...$arguments)));
    }

    public function receipt(string $student, string $pursuit, string $term, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new LoadDeterminationReceiptQuery(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($term),
            new EntityId($operation),
        )));
    }

    private function selection(#[\SensitiveParameter] ServerRequest $request): ?EnrollmentLoadPolicySelection
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) || !array_key_exists('policy_selection', $body) ||
            ($body['policy_selection'] !== null && !is_array($body['policy_selection']))
        ) {
            throw new ValidationException([
                [
                    'field' => 'policy_selection',
                    'message' => trans('Explicitly choose the current policy or a publication.'),
                ],
            ]);
        }
        return $body['policy_selection'] === null
        ? null : EnrollmentLoadPolicySelection::fromArray($body['policy_selection']);
    }

    public function policyChoices(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new EnrollmentLoadPolicyChoicesQuery(
            new EntityId($student),
            new EntityId($pursuit),
            $f->text('source', 7),
            $f->optionalText('cursor', 8192),
        )));
    }

    public function staffRecords(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->records($request, $student, $pursuit, 'staff');
    }

    public function ownerDetermination(
        string $student,
        string $pursuit,
        string $term,
        string $reference,
    ): ResponseInterface {
        return $this->determination($student, $pursuit, $term, $reference, 'owner');
    }

    public function advisorDetermination(
        string $student,
        string $pursuit,
        string $term,
        string $reference,
    ): ResponseInterface {
        return $this->determination($student, $pursuit, $term, $reference, 'advisor');
    }

    public function ownerRecords(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->records($request, $student, $pursuit, 'owner');
    }

    public function advisorRecords(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return $this->records($request, $student, $pursuit, 'advisor');
    }

    private function records(
        ServerRequest $request,
        string $student,
        string $pursuit,
        string $channel,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new LoadDeterminationsQuery(
            new EntityId($student),
            new EntityId($pursuit),
            $f->id('term_id'),
            $channel,
            $f->optionalId('after'),
        )));
    }

    private function determination(
        string $student,
        string $pursuit,
        string $term,
        string $reference,
        string $channel,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new LoadDeterminationQuery(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($term),
            new EntityId($reference),
            $channel,
        )));
    }
}
