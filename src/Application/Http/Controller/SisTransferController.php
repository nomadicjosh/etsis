<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Command\AddExternalCourseCommand;
use Domain\Transfer\Command\AddTransferInstitutionCommand;
use Domain\Transfer\Command\AwardTransferCreditCommand;
use Domain\Transfer\Command\EquateTransferCourseCommand;
use Domain\Transfer\Query\AwardedTransferCreditQuery;
use Domain\Transfer\Query\StudentTransferCreditsQuery;
use Domain\Transfer\Query\TransferCourseVersionsQuery;
use Domain\Transfer\ValueObject\TransferAwardRequest;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisTransferController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function institution(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new AddTransferInstitutionCommand($id, $f->text('code', 80), $f->text('name')));

        return new JsonResponse(['id' => $id->value], 201);
    }

    public function course(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new AddExternalCourseCommand(
            $id,
            $f->id('institution_id'),
            $f->text('code', 80),
            $f->text('title'),
        ));

        return new JsonResponse(['id' => $id->value], 201);
    }

    public function equate(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new EquateTransferCourseCommand(
            $id,
            $f->id('institution_id'),
            $f->id('external_course_id'),
            $f->id('course_id'),
            new DateRange($f->date('starts_on'), $f->optionalDate('ends_on')),
            $f->integer('minimum_grade_rank', 0, 10000),
            $f->integer('credits_milli', 1, 999999),
            $f->text('awarded_grade', 12),
        ));

        return new JsonResponse(['id' => $id->value], 201);
    }

    public function award(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $award = new TransferAwardRequest(
            $f->id('operation_id'),
            $f->id('student_id'),
            $f->id('equivalency_id'),
            $f->id('institution_id'),
            $f->id('term_id'),
            $f->date('completed_on'),
            $f->integer('grade_rank', 0, 10000),
            $f->text('revision', 64),
            $f->id('course_version_id'),
            $f->optionalId('assignment_id'),
        );
        $this->commands->execute(new AwardTransferCreditCommand($award));
        $credit = $this->queries->execute(new AwardedTransferCreditQuery($award));

        return new JsonResponse(['credit_id' => $credit->value], 201);
    }

    public function transcript(string $id): ResponseInterface
    {
        $student = new EntityId($id);

        return new JsonResponse([
            'student_id' => $student->value,
            'credits' => $this->queries->execute(new StudentTransferCreditsQuery($student)),
        ]);
    }

    public function courseVersions(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TransferCourseVersionsQuery(
            new EntityId($id),
            FormInput::from($request)->optionalText('cursor', 16384),
        )));
    }
}
