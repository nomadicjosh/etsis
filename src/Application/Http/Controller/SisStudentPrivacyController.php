<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\StudentDirectoryPrivacy;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentPrivacyController
{
    public function __construct(private StudentDirectoryPrivacy $privacy)
    {
    }

    public function application(string $id): ResponseInterface
    {
        return new JsonResponse($this->privacy->application(new EntityId($id)));
    }

    public function holdSubject(string $id): ResponseInterface
    {
        return new JsonResponse($this->privacy->holdSubject(new EntityId($id)));
    }

    public function applicant(string $id): ResponseInterface
    {
        return new JsonResponse($this->privacy->applicant(new EntityId($id)));
    }

    public function account(ServerRequest $request, string $id): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->privacy->account(new AccountId($id), $query->optionalId('student_id')));
    }

    public function show(ServerRequest $request, string $id): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->privacy->read(
            new EntityId($id),
            $query->has('person_id') ? $query->id('person_id') : null,
        ));
    }
}
