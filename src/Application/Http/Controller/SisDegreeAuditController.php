<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\ValueObject\ComponentCourseSharing;
use Domain\DegreeAudit\Command\CloneDegreeRequirementsCommand;
use Domain\DegreeAudit\Command\OpenDegreeRequirementsCommand;
use Domain\DegreeAudit\Command\PublishDegreeRequirementsCommand;
use Domain\DegreeAudit\Command\ReuseDegreeRequirementGroupsCommand;
use Domain\DegreeAudit\Command\SaveDegreeRequirementsCommand;
use Domain\DegreeAudit\Query\DegreeAuditTrialDocumentQuery;
use Domain\DegreeAudit\Query\DegreeRequirementsDraftQuery;
use Domain\DegreeAudit\Query\DegreeRequirementsDraftTrialQuery;
use Domain\DegreeAudit\Query\DegreeRequirementsPageQuery;
use Domain\DegreeAudit\Query\DegreeRequirementsPublicationReviewQuery;
use Domain\DegreeAudit\Query\DegreeRequirementsPublicationTrialQuery;
use Domain\DegreeAudit\Query\DegreeRequirementsVersionQuery;
use Domain\DegreeAudit\Query\DegreeRequirementsVersionsQuery;
use Domain\DegreeAudit\Query\OpenedDegreeRequirementsQuery;
use Domain\DegreeAudit\Query\PublishedDegreeRequirementsQuery;
use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use JsonException;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\TextResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisDegreeAuditController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function page(ServerRequest $request, string $program): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new DegreeRequirementsPageQuery(new EntityId($program), FormInput::from($request)->optionalId("after")),
        ));
    }
    public function specializationPage(
        ServerRequest $request,
        string $program,
        string $specialization,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new DegreeRequirementsPageQuery(
            new EntityId($program),
            FormInput::from($request)->optionalId('after'),
            new EntityId($specialization),
        )));
    }
    public function specializationOpen(
        ServerRequest $request,
        string $program,
        string $specialization,
    ): ResponseInterface {
        return $this->opened(
            new EntityId($program),
            FormInput::from($request)->id('academic_year_id'),
            new EntityId($specialization),
        );
    }
    public function open(ServerRequest $request, string $program): ResponseInterface
    {
        return $this->opened(new EntityId($program), FormInput::from($request)->id("academic_year_id"));
    }
    private function opened(EntityId $program, EntityId $year, ?EntityId $specialization = null): ResponseInterface
    {
        $this->commands->execute(
            new OpenDegreeRequirementsCommand($program, $year, EntityId::generate(), $specialization),
        );
        return new JsonResponse(
            $this->queries->execute(new OpenedDegreeRequirementsQuery($program, $year, $specialization)),
        );
    }
    public function view(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new DegreeRequirementsDraftQuery(new EntityId($id))));
    }
    /**
     * @throws JsonException
     */
    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $definition = is_array($body) ? $body["definition"] ?? null : null;
        if (!is_array($definition) || array_is_list($definition)) {
            throw new \InvalidArgumentException("Provide a requirement definition.");
        }
        $draft = new EntityId($id);
        $this->commands->execute(new SaveDegreeRequirementsCommand(
            $draft,
            FormInput::from($request)->integer("revision", 0),
            new AuditRequirementsV3($definition),
        ));
        return new JsonResponse($this->queries->execute(new DegreeRequirementsDraftQuery($draft)));
    }
    /**
     * @throws JsonException
     */
    public function test(ServerRequest $request, string $id): ResponseInterface
    {
        [$query, $scope] = $this->trial($request, $id);
        return new JsonResponse($this->queries->execute($query) + $scope);
    }

    /** The same authorized runtime test, as a PDF marked as a test; nothing is saved. */
    public function testDocument(ServerRequest $request, string $id): ResponseInterface
    {
        [$query] = $this->trial($request, $id);
        $bytes = $this->queries->execute(new DegreeAuditTrialDocumentQuery($query));
        return new TextResponse($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="test-degree-audit.pdf"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /**
     * @return array{0: DegreeRequirementsDraftTrialQuery|DegreeRequirementsPublicationTrialQuery,
     *     1: array<string,mixed>}
     */
    private function trial(ServerRequest $request, string $id): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new \InvalidArgumentException("Choose the audit source to test.");
        }
        $input = FormInput::from($request);
        $source = $input->text("source", 20);
        $includeExceptions = $input->boolean('include_exceptions');
        if ($includeExceptions && $source !== 'publication') {
            throw new ValidationException([
                ['field' => 'include_exceptions',
                    'message' => 'Choose an exact assigned publication to include approved exceptions.'],
            ]);
        }
        $companions = $body["companions"] ?? [];
        if (!is_array($companions) || !array_is_list($companions)) {
            throw new \InvalidArgumentException("Provide a list of specialization test sources.");
        }
        $sharing = array_key_exists("sharing", $body)
        ? ComponentCourseSharing::tryFrom($input->text("sharing", 30)) ??
        throw new \InvalidArgumentException("Choose a supported test sharing policy.")
        : null;
        $template = new EntityId($id);
        $student = $input->id('student_id');
        $assignment = $input->id('assignment_id');
        $version = $source === 'publication' ? $input->id('version_id') : null;
        $scope = ['trial_scope' => [
            'template_id' => $template->value,
            'student_id' => $student->value,
            'assignment_id' => $assignment->value,
            'source' => $source,
            'version_id' => $version?->value,
            'include_exceptions' => $includeExceptions,
        ]];

        if ($source === "publication") {
            if (array_key_exists("definition", $body) || array_key_exists("use_group_drafts", $body)) {
                throw new \InvalidArgumentException("A published audit test cannot override its retained definitions.");
            }
            return [new DegreeRequirementsPublicationTrialQuery(
                $template,
                $version,
                $student,
                $assignment,
                $companions,
                $sharing,
                $includeExceptions,
            ), $scope];
        }
        if ($source !== "draft" || !is_array($body["definition"] ?? null) || array_key_exists("version_id", $body)) {
            throw new \InvalidArgumentException("Provide a working draft or an exact published audit version.");
        }
        return [new DegreeRequirementsDraftTrialQuery(
            $template,
            $student,
            $assignment,
            new AuditRequirementsV3($body["definition"]),
            $input->boolean("use_group_drafts"),
            $companions,
            $sharing,
        ), $scope];
    }
    public function clone(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $draft = EntityId::generate();
        $this->commands->execute(new CloneDegreeRequirementsCommand(
            $draft,
            new EntityId($id),
            $f->id("version_id"),
            $f->id("program_id"),
            $f->id("academic_year_id"),
            $f->optionalId('specialization_id'),
        ));
        return new JsonResponse($this->queries->execute(new DegreeRequirementsDraftQuery($draft)), 201);
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new DegreeRequirementsPublicationReviewQuery(
                new EntityId($id),
                FormInput::from($request)->bodyText("reason"),
            ),
        ));
    }
    public function publish(ServerRequest $request, string $id): ResponseInterface
    {
        $draft = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 131072);
        $this->commands->execute(new PublishDegreeRequirementsCommand($draft, $token));
        return new JsonResponse($this->queries->execute(new PublishedDegreeRequirementsQuery($draft, $token)));
    }
    public function versions(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new DegreeRequirementsVersionsQuery(
            new EntityId($id),
            FormInput::from($request)->optionalText("cursor", 16384),
        )));
    }
    public function version(string $id, string $version): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new DegreeRequirementsVersionQuery(new EntityId($id), new EntityId($version))),
        );
    }
    public function reuse(ServerRequest $request, string $id): ResponseInterface
    {
        $draft = new EntityId($id);
        $this->commands->execute(
            new ReuseDegreeRequirementGroupsCommand($draft, FormInput::from($request)->integer("revision", 0)),
        );
        return new JsonResponse($this->queries->execute(new DegreeRequirementsDraftQuery($draft)));
    }
}
