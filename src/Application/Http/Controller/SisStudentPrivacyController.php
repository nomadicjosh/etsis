<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Query\AccountDirectoryPrivacyQuery;
use Domain\Student\Query\ApplicantDirectoryPrivacyQuery;
use Domain\Student\Query\ApplicationDirectoryPrivacyQuery;
use Domain\Student\Query\HoldSubjectDirectoryPrivacyQuery;
use Domain\Student\Query\StudentDirectoryPrivacyQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisStudentPrivacyController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function application(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ApplicationDirectoryPrivacyQuery(new EntityId($id))));
    }

    public function holdSubject(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new HoldSubjectDirectoryPrivacyQuery(new EntityId($id))));
    }

    public function applicant(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ApplicantDirectoryPrivacyQuery(new EntityId($id))));
    }

    public function account(ServerRequest $request, string $id): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(
            new AccountDirectoryPrivacyQuery(new AccountId($id), $query->optionalId('student_id')),
        ));
    }

    public function show(ServerRequest $request, string $id): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new StudentDirectoryPrivacyQuery(
            new EntityId($id),
            $query->has('person_id') ? $query->id('person_id') : null,
        )));
    }
}
