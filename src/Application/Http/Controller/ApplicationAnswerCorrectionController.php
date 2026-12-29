<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\KeepAdmissionDecisionAfterCorrectionCommand;
use Domain\Admissions\Command\RequestApplicationAnswerCorrectionCommand;
use Domain\Admissions\Command\ResolveApplicationAnswerCorrectionCommand;
use Domain\Admissions\Query\ApplicationAnswerCorrectionOutcomeQuery;
use Domain\Admissions\Query\ApplicationAnswerCorrectionsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Applicant requests to correct one submitted answer, and the admissions decision on each. */
final readonly class ApplicationAnswerCorrectionController
{
    private const array PRIVATE = ['Cache-Control' => 'private, no-store'];

    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function mine(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->listing($request, $id, true);
    }

    public function staff(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->listing($request, $id, false);
    }

    /** Records the request under the applicant's own identifier, then reads back its accepted result. */
    public function request(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $application = new EntityId($id);
        $requestId = $f->id('request_id');
        $field = $f->text('field', 40);
        $value = $this->value($request);
        $reason = $f->text('reason', 1000);
        $revision = $f->integer('application_revision');
        $this->commands->execute(new RequestApplicationAnswerCorrectionCommand(
            $application,
            $requestId,
            $field,
            $value,
            $reason,
            $revision,
        ));
        return new JsonResponse($this->queries->execute(new ApplicationAnswerCorrectionOutcomeQuery(
            $application,
            $requestId,
            'request',
            0,
            $revision,
            $reason,
            $value,
        )), 200, self::PRIVATE);
    }

    public function cancel(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->resolve($request, $id, 'cancel');
    }

    public function approve(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->resolve($request, $id, 'approve');
    }

    public function decline(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->resolve($request, $id, 'decline');
    }

    /** Keeps the recorded decision after a later answer correction; echoes only the requested scope. */
    public function keepDecision(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $application = new EntityId($id);
        $review = $f->id('review_id');
        $version = $f->integer('version');
        $this->commands->execute(new KeepAdmissionDecisionAfterCorrectionCommand(
            $application,
            $review,
            $version,
            $f->text('reason', 2000),
        ));
        return new JsonResponse([
            'kept' => true,
            'application_id' => $application->value,
            'id' => $review->value,
            'version' => $version + 1,
        ], 200, self::PRIVATE);
    }

    private function listing(ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new ApplicationAnswerCorrectionsQuery(
            new EntityId($id),
            $mine,
            $f->boolean('finished'),
            $f->optionalId('after'),
        )), 200, self::PRIVATE);
    }

    private function resolve(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $action,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $application = new EntityId($id);
        $requestId = $f->id('request_id');
        $version = $f->integer('version');
        $revision = $f->integer('application_revision');
        $reason = $f->text('reason', 1000);
        $value = $action === 'approve' ? $this->value($request) : null;
        $this->commands->execute(new ResolveApplicationAnswerCorrectionCommand(
            $application,
            $requestId,
            $action,
            $version,
            $revision,
            $reason,
            $value,
            $action === 'approve' ? $f->id('operation_id') : null,
        ));
        return new JsonResponse($this->queries->execute(new ApplicationAnswerCorrectionOutcomeQuery(
            $application,
            $requestId,
            $action,
            $version,
            $revision,
            $reason,
            $value,
        )), 200, self::PRIVATE);
    }

    /** The proposed answer: absent, text, a whole number or a confirmation, as the question's type records it. */
    private function value(#[\SensitiveParameter] ServerRequest $request): mixed
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists('value', $body)) {
            throw new InvalidArgumentException('A required field is missing or invalid.');
        }
        $value = $body['value'];
        if ($value !== null && !is_string($value) && !is_int($value) && !is_bool($value)) {
            throw new InvalidArgumentException('A required field is missing or invalid.');
        }
        return $value;
    }
}
