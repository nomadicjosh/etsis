<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\AcademicRecord\Command\DecideEarnedCeusCommand;
use Domain\AcademicRecord\Query\EarnedCeuDecisionQuery;
use Domain\AcademicRecord\Query\EarnedCeuHistoryQuery;
use Domain\AcademicRecord\Query\EarnedCeuQuery;
use Domain\AcademicRecord\Query\EarnedCeuReceiptQuery;
use Domain\AcademicRecord\Query\EarnedCeuRecordsQuery;
use Domain\AcademicRecord\Query\EarnedCeuReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisEarnedCeuController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function records(ServerRequest $request, string $student): JsonResponse
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new EarnedCeuRecordsQuery(
            new EntityId($student),
            $input->optionalId('after'),
            $input->boolean('removed'),
            $input->optionalId('enrollment_id'),
        )));
    }

    public function view(ServerRequest $request, string $student, string $section, string $enrollment): JsonResponse
    {
        return new JsonResponse($this->queries->execute(new EarnedCeuQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            FormInput::from($request)->boolean('removed'),
        )));
    }

    public function review(ServerRequest $request, string $student, string $section, string $enrollment): JsonResponse
    {
        $input = FormInput::from($request);
        $body = $request->getParsedBody();
        if (
            !array_key_exists('earned_milli', $body) ||
            ($body['earned_milli'] !== null && !is_int($body['earned_milli']))
        ) {
            throw new ValidationException([['field' => 'earned_milli', 'message' =>
                trans('Choose explicit earned CEUs or revoke a recorded award.')]]);
        }
        return new JsonResponse($this->queries->execute(new EarnedCeuReviewQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $input->integer('expected_version', 0),
            $input->integer('expected_position', 1),
            $body['earned_milli'],
            $input->text('effective_on', 10),
            $input->text('reason', 1000),
            $input->requiredBoolean('acknowledged'),
            $input->optionalText('completed_on', 10),
        )));
    }

    public function confirm(ServerRequest $request, string $student, string $section, string $enrollment): JsonResponse
    {
        $input = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body['command'] ?? null)) {
            throw new ValidationException([['field' => 'command', 'message' => trans('Review earned CEUs again.')]]);
        }
        $token = $input->text('review_token', 8192);
        $this->commands->execute(new DecideEarnedCeusCommand(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $body['command'],
            $token,
        ));
        // Reads back this actor's confirmed decision under the same checks; records nothing.
        return new JsonResponse($this->queries->execute(new EarnedCeuDecisionQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $body['command'],
            $token,
        )));
    }

    public function receipt(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
        string $operation,
    ): JsonResponse {
        return new JsonResponse($this->queries->execute(new EarnedCeuReceiptQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            new EntityId($operation),
            compare: ($request->getQueryParams()['compare'] ?? null) === '1',
        )));
    }

    public function history(ServerRequest $request, string $student, string $section, string $enrollment): JsonResponse
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new EarnedCeuHistoryQuery(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $input->optionalText('cursor', 8192),
            $input->boolean('removed'),
            $input->optionalId('decision_id'),
        )));
    }
}
