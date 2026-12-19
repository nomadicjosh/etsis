<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\ChangeSectionCommand;
use Domain\Registration\Query\SectionChangeChoicesQuery;
use Domain\Registration\Query\SectionChangeReceiptQuery;
use Domain\Registration\Query\SectionChangeReviewQuery;
use Domain\Registration\ValueObject\SectionChangeSelection;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Browser entry points fix the authorization channel; clients cannot select staff authority. */
final readonly class SectionChangeController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function staffChoices(ServerRequest $request): ResponseInterface
    {
        return $this->choices($request, true);
    }

    public function studentChoices(ServerRequest $request): ResponseInterface
    {
        return $this->choices($request, false);
    }

    public function staffReview(ServerRequest $request): ResponseInterface
    {
        return $this->review($request, true);
    }

    public function studentReview(ServerRequest $request): ResponseInterface
    {
        return $this->review($request, false);
    }

    public function staffCommit(ServerRequest $request): ResponseInterface
    {
        return $this->commit($request, true);
    }

    public function studentCommit(ServerRequest $request): ResponseInterface
    {
        return $this->commit($request, false);
    }

    public function staffReceipt(string $student, string $id): ResponseInterface
    {
        return $this->receipt(new EntityId($student), new EntityId($id), true);
    }

    public function studentReceipt(string $student, string $id): ResponseInterface
    {
        return $this->receipt(new EntityId($student), new EntityId($id), false);
    }

    private function choices(ServerRequest $request, bool $byStaff): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new SectionChangeChoicesQuery(
                $f->id("student_id"),
                $f->id("from_section_id"),
                $f->id("from_enrollment_id"),
                $byStaff,
                $f->search("search", 80),
                $f->optionalId("after"),
            )),
        );
    }

    private function selection(ServerRequest $request): SectionChangeSelection
    {
        $f = FormInput::from($request);
        return new SectionChangeSelection(
            $f->id("student_id"),
            $f->id("from_section_id"),
            $f->id("to_section_id"),
            $f->id("from_enrollment_id"),
            $f->optionalInteger("credits_milli"),
        );
    }

    private function commit(ServerRequest $request, bool $byStaff): ResponseInterface
    {
        $f = FormInput::from($request);
        $selection = $this->selection($request);
        $operation = $f->id("operation_id");
        $this->commands->execute(new ChangeSectionCommand(
            $operation,
            $selection,
            $f->text("revision", 64),
            $f->text("review_token", 8192),
            $byStaff,
        ));
        return $this->receipt($selection->student, $operation, $byStaff);
    }

    private function review(ServerRequest $request, bool $byStaff): ResponseInterface
    {
        $review = new SectionChangeReviewQuery($this->selection($request), $byStaff);
        return new JsonResponse($this->queries->execute($review));
    }

    private function receipt(EntityId $student, EntityId $operation, bool $byStaff): ResponseInterface
    {
        $receipt = new SectionChangeReceiptQuery($student, $operation, $byStaff);
        return new JsonResponse($this->queries->execute($receipt));
    }
}
