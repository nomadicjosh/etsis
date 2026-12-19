<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\Framework\Http\BaseController;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\CorrectInstitutionalIdCommand;
use Domain\Admissions\Command\EnterAdmissionApplicationCommand;
use Domain\Admissions\Query\AdmissionPersonQuery;
use Domain\Admissions\Query\AdmittedStudentQuery;
use Domain\Admissions\Query\EnteredAdmissionApplicationQuery;
use Domain\Admissions\Query\InstitutionalIdCorrectionQuery;
use Domain\Admissions\Query\InstitutionalIdReceiptQuery;
use Domain\Admissions\Query\PersonByInstitutionalIdQuery;
use Domain\Person\Command\CreateStaffPersonCommand;
use Domain\Person\Query\StaffCreatedPersonQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final class SisAdmissionsController extends BaseController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {
    }

    public function createPerson(ServerRequest $request): ResponseInterface
    {
        $data = $this->data($request);
        $person = [
            FormInput::from($request)->id('operation_id'),
            $this->text($data, "given_name"),
            $this->text($data, "family_name"),
            $this->text($data, 'email'),
            $this->optionalInstitutionalId($data),
        ];
        $this->commands->execute(new CreateStaffPersonCommand(...$person));
        return new JsonResponse($this->queries->execute(new StaffCreatedPersonQuery(...$person)), 201);
    }

    public function apply(ServerRequest $request): ResponseInterface
    {
        $data = $this->data($request);
        $application = [
            FormInput::from($request)->id("application_id"),
            new EntityId($this->text($data, "person_id")),
            new EntityId($this->text($data, "program_id")),
            new EntityId($this->text($data, "entry_term_id")),
        ];
        $this->commands->execute(new EnterAdmissionApplicationCommand(...$application));
        return new JsonResponse($this->queries->execute(new EnteredAdmissionApplicationQuery(...$application)), 201);
    }

    public function student(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmittedStudentQuery(new EntityId($id))));
    }

    public function person(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionPersonQuery(new EntityId($id))));
    }

    public function lookupPerson(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PersonByInstitutionalIdQuery(
            FormInput::from($request)->text("institutional_id", 32),
        )));
    }

    public function institutionalIdReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $data = $this->data($request);
        if (array_key_exists('submission', $data) && !is_array($data['submission'])) {
            throw new InvalidArgumentException('Supply the original institutional ID correction.');
        }
        return new JsonResponse(['receipt' => $this->queries->execute(new InstitutionalIdReceiptQuery(
            new EntityId($id),
            FormInput::from($request)->integer('version', 1),
            $data['submission'] ?? null,
        ))]);
    }

    public function updateInstitutionalId(ServerRequest $request, string $id): ResponseInterface
    {
        $data = $this->data($request);
        if (!array_key_exists('institutional_id', $data)) {
            throw new InvalidArgumentException('Supply an institutional ID or explicitly request generation.');
        }
        $correction = [
            new EntityId($id),
            $this->optionalInstitutionalId($data),
            FormInput::from($request)->integer("identity_version"),
            FormInput::from($request)->bodyText('reason'),
        ];
        $this->commands->execute(new CorrectInstitutionalIdCommand(...$correction));
        return new JsonResponse($this->queries->execute(new InstitutionalIdCorrectionQuery(...$correction)));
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
