<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\Framework\Http\BaseController;
use Domain\Admissions\Service\AdmissionsService;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final class SisAdmissionsController extends BaseController
{
    public function __construct(
        private readonly AdmissionsService $service,
        private readonly \Domain\Person\Service\PersonRegistrationService $registration
    ) {
    }

    public function createPerson(ServerRequest $request): ResponseInterface
    {
        $data = $this->data($request);
        $person = $this->registration->staff(
            FormInput::from($request)->id('operation_id'),
            $this->text($data, "given_name"),
            $this->text($data, "family_name"),
            $this->text($data, 'email'),
            $this->optionalInstitutionalId($data),
        );

        return new JsonResponse(
            [
                "id" => $person->id->value,
                "institutional_id" => $person->institutionalId->value,
                "identity_version" => $person->identityVersion,
            ],
            201,
        );
    }

    public function apply(ServerRequest $request): ResponseInterface
    {
        $data = $this->data($request);
        $application = $this->service->apply(
            new EntityId($this->text($data, "person_id")),
            new EntityId($this->text($data, "program_id")),
            new EntityId($this->text($data, "entry_term_id")),
            FormInput::from($request)->id("application_id"),
        );

        return new JsonResponse(
            ["id" => $application->id->value, "status" => $application->status->value],
            201,
        );
    }

    public function student(string $id): ResponseInterface
    {
        $profile = $this->service->studentProfile(new EntityId($id));
        $student = $profile->student;

        return new JsonResponse([
            "id" => $student->id->value,
            "person_id" => $student->personId->value,
            "institutional_id" => $profile->person->institutionalId->value,
            "program_id" => $student->programId->value,
            "entry_term_id" => $student->entryTermId->value,
            "active" => $student->active,
        ]);
    }

    public function person(string $id): ResponseInterface
    {
        $person = $this->service->person(new EntityId($id));

        return new JsonResponse([
            "id" => $person->id->value,
            "given_name" => $person->givenName,
            "family_name" => $person->familyName,
            "institutional_id" => $person->institutionalId->value,
            "identity_version" => $person->identityVersion,
        ]);
    }

    public function lookupPerson(ServerRequest $request): ResponseInterface
    {
        $person = $this->service->personByInstitutionalId(
            FormInput::from($request)->text("institutional_id", 32),
        );

        return new JsonResponse([
            "id" => $person->id->value,
            "institutional_id" => $person->institutionalId->value,
            "given_name" => $person->givenName,
            "family_name" => $person->familyName,
            "identity_version" => $person->identityVersion,
        ]);
    }

    public function institutionalIdReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $data = $this->data($request);
        if (array_key_exists('submission', $data) && !is_array($data['submission'])) {
            throw new InvalidArgumentException('Supply the original institutional ID correction.');
        }
        return new JsonResponse(['receipt' => $this->service->institutionalIdReceipt(
            new EntityId($id),
            FormInput::from($request)->integer('version', 1),
            $data['submission'] ?? null,
        )]);
    }

    public function updateInstitutionalId(ServerRequest $request, string $id): ResponseInterface
    {
        $data = $this->data($request);
        if (!array_key_exists('institutional_id', $data)) {
            throw new InvalidArgumentException('Supply an institutional ID or explicitly request generation.');
        }
        $person = $this->service->updateInstitutionalId(
            new EntityId($id),
            $this->optionalInstitutionalId($data),
            FormInput::from($request)->integer("identity_version"),
            FormInput::from($request)->bodyText('reason'),
        );

        return new JsonResponse([
            "id" => $person->id->value,
            "institutional_id" => $person->institutionalId->value,
            "identity_version" => $person->identityVersion,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function optionalInstitutionalId(array $data): ?string
    {
        if (!isset($data["institutional_id"])) {
            return null;
        }
        if (!is_string($data["institutional_id"])) {
            throw new InvalidArgumentException(
                "Institutional IDs must be strings to preserve leading zeros.",
            );
        }

        return $data["institutional_id"];
    }

    /** @return array<string, mixed> */
    private function data(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new InvalidArgumentException("A parsed form body is required.");
        }

        return $body;
    }

    /** @param array<string, mixed> $data */
    private function text(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key]) || trim($data[$key]) === "") {
            throw new InvalidArgumentException("A required field is missing or invalid.");
        }

        return trim($data[$key]);
    }
}
