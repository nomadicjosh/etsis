<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\Http\RegistrationPlanInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\ConfirmRegistrationCommand;
use Domain\Registration\Command\ConfirmRegistrationPlanCommand;
use Domain\Registration\Enum\EnrollmentBasis;
use Domain\Registration\Query\RegistrationBatchReceiptQuery;
use Domain\Registration\Query\RegistrationPlanReceiptQuery;
use Domain\Registration\Query\RegistrationPlanReviewQuery;
use Domain\Registration\Query\RegistrationReviewQuery;
use Domain\Registration\Query\SingleRegistrationReceiptQuery;
use Domain\Registration\ValueObject\RegistrationBatchSelection;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisRegistrationBatchController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RegistrationReviewQuery($this->selection($request))));
    }

    public function commit(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id("operation_id");
        $this->commands->execute(new ConfirmRegistrationCommand(
            $operation,
            $this->selection($request),
            $f->text("revision", 64),
            $f->text("review_token", 8192),
        ));
        return new JsonResponse($this->queries->execute(new RegistrationBatchReceiptQuery($operation)));
    }

    public function reviewPlan(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new RegistrationPlanReviewQuery(RegistrationPlanInput::selection($request), true),
        ));
    }

    public function commitPlan(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id("operation_id");
        $selection = RegistrationPlanInput::selection($request);
        $this->commands->execute(new ConfirmRegistrationPlanCommand(
            $operation,
            $selection,
            $f->text("revision", 64),
            $f->text("review_token", 8192),
            true,
        ));
        return new JsonResponse($this->queries->execute(
            new RegistrationPlanReceiptQuery($selection->student, $operation, true),
        ));
    }

    public function studentRegistrationReceipt(string $student, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new SingleRegistrationReceiptQuery(new EntityId($student), new EntityId($id), true),
        ));
    }

    public function studentScheduleReceipt(string $student, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new RegistrationPlanReceiptQuery(new EntityId($student), new EntityId($id), true),
        ));
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RegistrationBatchReceiptQuery(new EntityId($id))));
    }

    private function selection(ServerRequest $request): RegistrationBatchSelection
    {
        $body = $request->getParsedBody();
        $students = is_array($body) ? ($body['student_ids'] ?? null) : null;
        if (!is_array($students) || !array_is_list($students) || count($students) > RegistrationBatchSelection::LIMIT) {
            throw new ValidationException([
                ['field' => 'students', 'message' => trans('Select 1–25 distinct students.')],
            ]);
        }
        $ids = [];
        foreach ($students as $id) {
            if (!is_string($id)) {
                throw new ValidationException([
                    ['field' => 'students', 'message' => trans('Select valid student records.')],
                ]);
            }
            $ids[] = new EntityId($id);
        }
        return new RegistrationBatchSelection(FormInput::from($request)->id('section_id'), ...$ids)
            ->withCreditChoices(RegistrationPlanInput::credits($request))
            ->withBasis(EnrollmentBasis::parse(FormInput::from($request)->optionalText("basis", 16) ?? "standard"));
    }
}
