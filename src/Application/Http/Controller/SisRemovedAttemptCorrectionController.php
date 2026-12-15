<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRemovedAttemptCorrectionController
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    public function view(string $student, string $section, string $enrollment): ResponseInterface
    {
        return new JsonResponse($this->corrections->view(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
        ));
    }

    public function compare(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->corrections->compare(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $input->id('later_enrollment_id'),
            $input->boolean('later_removed'),
        ));
    }

    public function review(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->corrections->review(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $input->integer('expected_version', 0),
            $input->integer('registered_milli', 0, 999999),
            $input->text('reason', 1000),
        ));
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        return new JsonResponse($this->corrections->history(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            FormInput::from($request)->optionalText('cursor', 8192),
        ));
    }

    public function confirm(
        ServerRequest $request,
        string $student,
        string $section,
        string $enrollment,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->corrections->confirm(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            $input->id('operation_id'),
            $input->integer('expected_version', 0),
            $input->integer('registered_milli', 0, 999999),
            $input->text('reason', 1000),
            $input->text('review_token', 8192),
        ));
    }

    public function findReceipt(ServerRequest $request, string $student): ResponseInterface
    {
        return new JsonResponse($this->corrections->findReceipt(
            new EntityId($student),
            FormInput::from($request)->id('operation_id'),
        ));
    }

    public function receipt(string $student, string $section, string $enrollment, string $operation): ResponseInterface
    {
        return new JsonResponse($this->corrections->receipt(
            new EntityId($student),
            new EntityId($section),
            new EntityId($enrollment),
            new EntityId($operation),
        ));
    }
}
