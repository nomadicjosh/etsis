<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\Http\RegistrationPlanInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\DropCoursesCommand;
use Domain\Registration\Query\CourseDropChoicesQuery;
use Domain\Registration\Query\CourseDropPlanReceiptQuery;
use Domain\Registration\Query\CourseDropPlanReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisCourseDropPlanController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function staffChoices(ServerRequest $request): ResponseInterface
    {
        return $this->choices($request, true);
    }
    public function ownerChoices(ServerRequest $request): ResponseInterface
    {
        return $this->choices($request, false);
    }
    public function staffReview(ServerRequest $request): ResponseInterface
    {
        return $this->review($request, true);
    }
    public function ownerReview(ServerRequest $request): ResponseInterface
    {
        return $this->review($request, false);
    }
    public function staffCommit(ServerRequest $request): ResponseInterface
    {
        return $this->commit($request, true);
    }
    public function ownerCommit(ServerRequest $request): ResponseInterface
    {
        return $this->commit($request, false);
    }
    public function staffReceipt(string $id): ResponseInterface
    {
        return $this->receipt(new EntityId($id), true);
    }
    public function studentReceipt(string $student, string $id): ResponseInterface
    {
        return $this->receipt(new EntityId($id), true, new EntityId($student));
    }
    public function ownerReceipt(string $id): ResponseInterface
    {
        return $this->receipt(new EntityId($id), false);
    }
    private function choices(ServerRequest $request, bool $staff): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new CourseDropChoicesQuery(
            $f->id('student_id'),
            $staff,
            $f->search(maximum: 80),
            $f->optionalId('after'),
        )));
    }
    private function review(ServerRequest $request, bool $staff): ResponseInterface
    {
        $selection = RegistrationPlanInput::selection($request);
        $references = $request->getParsedBody()['enrollment_ids'] ?? null;
        $expected = [];
        foreach ($selection->sections as $section) {
            $value = is_array($references) ? ($references[$section->value] ?? null) : null;
            if (!is_string($value) || count($references) !== count($selection->sections)) {
                throw new ValidationException([[
                    'field' => 'enrollment_ids',
                    'message' => \Codefy\Framework\Helpers\trans('Select the current registration for each course.'),
                ]]);
            }
            $expected[$section->value] = new EntityId($value);
        }
        return new JsonResponse($this->queries->execute(new CourseDropPlanReviewQuery($selection, $staff, $expected)));
    }
    private function commit(ServerRequest $request, bool $staff): ResponseInterface
    {
        $f = FormInput::from($request);
        $selection = RegistrationPlanInput::selection($request);
        $operation = $f->id('operation_id');
        $this->commands->execute(new DropCoursesCommand(
            $selection,
            $operation,
            $f->text('revision', 64),
            $f->text('review_token', 8192),
            $staff,
        ));
        // Staff read back only their own confirmation for this student; owners read their own.
        return $this->receipt($operation, $staff, $staff ? $selection->student : null);
    }

    private function receipt(EntityId $operation, bool $staff, ?EntityId $student = null): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseDropPlanReceiptQuery($operation, $staff, $student)));
    }
}
