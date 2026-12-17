<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\DegreeAudit\Service\RequirementsService;
use Domain\DegreeAudit\Service\DegreeAuditTrialService;
use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\Shared\ValueObject\EntityId;
use JsonException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisDegreeAuditController
{
    public function __construct(private RequirementsService $service, private DegreeAuditTrialService $trials)
    {
    }
    public function page(ServerRequest $request, string $program): ResponseInterface
    {
        return new JsonResponse(
            $this->service->page(new EntityId($program), FormInput::from($request)->optionalId("after")),
        );
    }
    public function specializationPage(
        ServerRequest $request,
        string $program,
        string $specialization,
    ): ResponseInterface {
        return new JsonResponse($this->service->page(
            new EntityId($program),
            FormInput::from($request)->optionalId('after'),
            new EntityId($specialization),
        ));
    }
    public function specializationOpen(
        ServerRequest $request,
        string $program,
        string $specialization,
    ): ResponseInterface {
        return new JsonResponse($this->service->open(
            new EntityId($program),
            FormInput::from($request)->id('academic_year_id'),
            new EntityId($specialization),
        ));
    }
    public function open(ServerRequest $request, string $program): ResponseInterface
    {
        return new JsonResponse(
            $this->service->open(new EntityId($program), FormInput::from($request)->id("academic_year_id")),
        );
    }
    public function view(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->view(new EntityId($id)));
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
        return new JsonResponse(
            $this->service->save(
                new EntityId($id),
                FormInput::from($request)->integer("revision", 0),
                new AuditRequirementsV3($definition),
            ),
        );
    }
    /**
     * @throws JsonException
     */
    public function test(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new \InvalidArgumentException("Choose the audit source to test.");
        }
        $input = FormInput::from($request);
        $source = $input->text("source", 20);
        $includeExceptions = $input->boolean('include_exceptions');
        if ($includeExceptions && $source !== 'publication') {
            throw new \Domain\Shared\Exception\ValidationException([
                ['field' => 'include_exceptions',
                    'message' => 'Choose an exact assigned publication to include approved exceptions.'],
            ]);
        }
        $companions = $body["companions"] ?? [];
        if (!is_array($companions) || !array_is_list($companions)) {
            throw new \InvalidArgumentException("Provide a list of specialization test sources.");
        }
        $sharing = array_key_exists("sharing", $body)
        ? \Domain\Catalog\ValueObject\ComponentCourseSharing::tryFrom($input->text("sharing", 30)) ??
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
            return new JsonResponse(
                $this->trials->testPublication(
                    $template,
                    $version,
                    $student,
                    $assignment,
                    companions: $companions,
                    sharing: $sharing,
                    includeExceptions: $includeExceptions,
                ) + $scope,
            );
        }
        if ($source !== "draft" || !is_array($body["definition"] ?? null) || array_key_exists("version_id", $body)) {
            throw new \InvalidArgumentException("Provide a working draft or an exact published audit version.");
        }
        return new JsonResponse(
            $this->trials->test(
                $template,
                $student,
                $assignment,
                new AuditRequirementsV3($body["definition"]),
                $input->boolean("use_group_drafts"),
                companions: $companions,
                sharing: $sharing,
            ) + $scope,
        );
    }
    public function clone(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->cloneTo(
                new EntityId($id),
                $f->id("version_id"),
                $f->id("program_id"),
                $f->id("academic_year_id"),
                $f->optionalId('specialization_id'),
            ),
            201,
        );
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->service->review(new EntityId($id), FormInput::from($request)->bodyText("reason")),
        );
    }
    public function publish(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->service->publish(
                new EntityId($id),
                FormInput::from($request)->text("review_token", 131072),
            ),
        );
    }
    public function versions(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->service->versions(
                new EntityId($id),
                FormInput::from($request)->optionalText("cursor", 16384),
            ),
        );
    }
    public function version(string $id, string $version): ResponseInterface
    {
        return new JsonResponse($this->service->version(new EntityId($id), new EntityId($version)));
    }
    public function reuse(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->service->reuseLegacy(new EntityId($id), FormInput::from($request)->integer("revision", 0)),
        );
    }
}
