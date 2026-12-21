<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\AcademicRecord\Command\CommitWorkPursuitCommand;
use Domain\AcademicRecord\Command\CommitWorkReuseCommand;
use Domain\AcademicRecord\Query\WorkPursuitDecisionQuery;
use Domain\AcademicRecord\Query\WorkPursuitHistoryQuery;
use Domain\AcademicRecord\Query\WorkPursuitPageQuery;
use Domain\AcademicRecord\Query\WorkPursuitReceiptQuery;
use Domain\AcademicRecord\Query\WorkPursuitReviewQuery;
use Domain\AcademicRecord\Query\WorkPursuitsQuery;
use Domain\AcademicRecord\Query\WorkReuseDecisionQuery;
use Domain\AcademicRecord\Query\WorkReuseReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisWorkPursuitController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function page(ServerRequest $request, string $student): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WorkPursuitPageQuery(
            new EntityId($student),
            FormInput::from($request)->optionalId('after'),
            FormInput::from($request)->optionalId('assignment_id'),
        )));
    }

    public function pursuits(ServerRequest $request, string $student): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WorkPursuitsQuery(
            new EntityId($student),
            FormInput::from($request)->optionalId('after'),
        )));
    }

    public function receipt(ServerRequest $request, string $student, string $credit): ResponseInterface
    {
        return new JsonResponse(['receipt' => $this->queries->execute(new WorkPursuitReceiptQuery(
            new EntityId($student),
            FormInput::from($request)->id('operation_id'),
            credit: new EntityId($credit),
        ))]);
    }

    public function reuseReceipt(ServerRequest $request, string $student): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse(['receipt' => $this->queries->execute(new WorkPursuitReceiptQuery(
            new EntityId($student),
            $form->id('operation_id'),
            receiving: $form->id('assignment_id'),
        ))]);
    }

    public function history(ServerRequest $request, string $student, string $credit): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WorkPursuitHistoryQuery(
            new EntityId($student),
            new EntityId($credit),
            FormInput::from($request)->optionalText('cursor', 4096),
        )));
    }

    public function review(ServerRequest $request, string $student, string $credit): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new WorkPursuitReviewQuery(
            new EntityId($student),
            new EntityId($credit),
            $form->id('assignment_id'),
            $form->text('action', 32),
            $form->bodyText('reason'),
        )));
    }

    public function commit(ServerRequest $request, string $student, string $credit): ResponseInterface
    {
        $token = FormInput::from($request)->text('review_token', 16384);
        $this->commands->execute(new CommitWorkPursuitCommand(new EntityId($student), new EntityId($credit), $token));
        // Reads back this reviewer's committed decision under the same checks; records nothing.
        return new JsonResponse($this->queries->execute(new WorkPursuitDecisionQuery(
            new EntityId($student),
            new EntityId($credit),
            $token,
        )));
    }

    public function reviewReuse(ServerRequest $request, string $student): ResponseInterface
    {
        $form = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['credit_ids'] ?? null)) {
            throw new ValidationException([
                ['field' => 'credit_ids', 'message' => trans('Choose academic records to review for reuse.')],
            ]);
        }
        return new JsonResponse($this->queries->execute(new WorkReuseReviewQuery(
            new EntityId($student),
            $form->id('assignment_id'),
            $body['credit_ids'],
            $form->bodyText('reason'),
        )));
    }

    public function commitReuse(ServerRequest $request, string $student): ResponseInterface
    {
        $token = FormInput::from($request)->text('review_token', 65536);
        $this->commands->execute(new CommitWorkReuseCommand(new EntityId($student), $token));
        // Reads back this reviewer's committed reuse under the same checks; records nothing.
        return new JsonResponse($this->queries->execute(new WorkReuseDecisionQuery(new EntityId($student), $token)));
    }
}
