<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Person\Service\DirectoryPrivacyService;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class DirectoryPrivacyController
{
    public function __construct(private DirectoryPrivacyService $service)
    {
    }

    public function view(): ResponseInterface
    {
        return new JsonResponse($this->service->view());
    }

    public function decisionReceipt(string $reference): ResponseInterface
    {
        return new JsonResponse($this->service->decisionReceipt(new EntityId($reference)));
    }

    public function choose(ServerRequest $request): ResponseInterface
    {
        $fields = FormInput::from($request);
        return new JsonResponse($this->service->choose(new DirectoryPrivacyChoice(
            person: $fields->id('person_id'),
            student: $fields->id('student_id'),
            operation: $fields->id('operation_id'),
            identityVersion: $fields->integer('identity_version', 0, 2147483647),
            version: $fields->integer('version', 0, 1999),
            legacyRevision: $fields->text('legacy_revision', 64),
            action: $fields->text('action', 12),
            confirmed: $fields->requiredBoolean('confirmed'),
        )));
    }
}
