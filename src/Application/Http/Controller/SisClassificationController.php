<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\AssignCourseClassificationsCommand;
use Domain\Catalog\Command\SaveClassificationCommand;
use Domain\Catalog\Command\SaveReportingHierarchyCommand;
use Domain\Catalog\Command\SaveTermReportingDefaultCommand;
use Domain\Catalog\Enum\ClassificationKind;
use Domain\Catalog\Query\ClassificationQuery;
use Domain\Catalog\Query\ClassificationsQuery;
use Domain\Catalog\Query\CourseClassificationsQuery;
use Domain\Catalog\Query\ReportingHierarchyQuery;
use Domain\Catalog\Query\TermReportingDefaultQuery;
use Domain\Registration\Command\AssignSectionClassificationsCommand;
use Domain\Registration\Query\SectionClassificationsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisClassificationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function page(
        ServerRequest $request,
        string $kind,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ClassificationsQuery(
            $this->kind($kind),
            $input->search(),
            $input->optionalId("after"),
        )));
    }

    public function save(
        ServerRequest $request,
        string $kind,
    ): ResponseInterface {
        $input = FormInput::from($request);
        $category = $this->kind($kind);
        $id = $input->optionalId("id");
        $newId = EntityId::generate();
        $this->commands->execute(new SaveClassificationCommand(
            $category,
            $id,
            $newId,
            $input->text("code", 40),
            $input->text("title", 191),
            $input->requiredBoolean("active"),
            $input->optionalText("revision", 64),
            $input->optionalId("school_id"),
        ));
        return new JsonResponse($this->queries->execute(new ClassificationQuery($category, $id ?? $newId)));
    }

    public function course(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseClassificationsQuery(new EntityId($id))));
    }

    public function assign(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $body = $request->getParsedBody();
        foreach (ClassificationKind::courseKinds() as $kind) {
            if (
                !is_array($body) ||
                !array_key_exists($kind->value . "_id", $body)
            ) {
                throw new InvalidArgumentException(
                    trans("Provide all three course classification choices."),
                );
            }
        }
        $input = FormInput::from($request);
        $this->commands->execute(new AssignCourseClassificationsCommand(
            new EntityId($id),
            $input->optionalId("department_id"),
            $input->optionalId("academic_level_id"),
            $input->optionalId("course_level_id"),
            $input->text("revision", 64),
        ));
        return new JsonResponse(["status" => "saved"]);
    }

    public function section(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SectionClassificationsQuery(new EntityId($id))));
    }

    public function termDefault(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TermReportingDefaultQuery(new EntityId($id))));
    }

    public function saveTermDefault(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        $term = new EntityId($id);
        $this->commands->execute(new SaveTermReportingDefaultCommand(
            $term,
            $input->requiredNullableId('reporting_group_id'),
            $input->text('revision', 64),
        ));
        return new JsonResponse($this->queries->execute(new TermReportingDefaultQuery($term)));
    }

    public function reportingHierarchy(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ReportingHierarchyQuery(new EntityId($id))));
    }

    public function saveReportingHierarchy(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        $group = new EntityId($id);
        $this->commands->execute(new SaveReportingHierarchyCommand(
            $group,
            $input->requiredNullableId('parent_id'),
            $input->text('revision', 64),
        ));
        return new JsonResponse($this->queries->execute(new ReportingHierarchyQuery($group)));
    }

    public function assignSection(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $body = $request->getParsedBody();
        foreach (["instructional_method_id", "campus_id", "reporting_group_id"] as $key) {
            if (!is_array($body) || !array_key_exists($key, $body)) {
                throw new InvalidArgumentException(
                    trans("Provide all three section classification choices."),
                );
            }
        }
        $input = FormInput::from($request);
        $this->commands->execute(new AssignSectionClassificationsCommand(
            new EntityId($id),
            $input->optionalId("instructional_method_id"),
            $input->optionalId("campus_id"),
            $input->requiredNullableId("reporting_group_id"),
            $input->text("revision", 64),
        ));
        return new JsonResponse(["status" => "saved"]);
    }

    private function kind(string $kind): ClassificationKind
    {
        return ClassificationKind::tryFrom($kind) ??
        throw new InvalidArgumentException(
            trans("Choose a supported classification category."),
        );
    }
}
