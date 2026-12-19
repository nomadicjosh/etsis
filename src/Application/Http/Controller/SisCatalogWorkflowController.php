<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\CloneCourseCommand;
use Domain\Catalog\Command\PublishOfferingPlanCommand;
use Domain\Catalog\Command\SaveOfferingPlanCommand;
use Domain\Catalog\Query\CourseCloneQuery;
use Domain\Catalog\Query\CourseCloneReviewQuery;
use Domain\Catalog\Query\OfferingPlanQuery;
use Domain\Catalog\Query\OfferingPlanReviewQuery;
use Domain\Catalog\Query\OfferingPlansQuery;
use Domain\Catalog\Query\OfferingPublicationReviewQuery;
use Domain\Catalog\Query\OfferingPublicationSetupQuery;
use Domain\Catalog\ValueObject\DraftSection;
use Domain\Catalog\ValueObject\OfferingPlan;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Enum\DeliveryMode;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisCatalogWorkflowController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function cloneReview(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseCloneReviewQuery(new EntityId($id))));
    }

    public function cloneCommit(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $ids = $this->list($request, "prerequisites", 100);
        foreach ($ids as $value) {
            if (!is_string($value)) {
                throw new ValidationException([
                    ["field" => "prerequisites", "message" => trans("Choose valid prerequisites.")],
                ]);
            }
        }
        $operation = $f->id("operation_id");
        $this->commands->execute(new CloneCourseCommand(
            new EntityId($id),
            $operation,
            $f->text("code", 80),
            $f->text("title"),
            $f->integer("credits_milli", 0, 999999),
            array_map(static fn(string $value): EntityId => new EntityId($value), $ids),
            $f->text("revision", 64),
        ));
        return new JsonResponse($this->queries->execute(new CourseCloneQuery($operation)), 201);
    }

    public function cloneSaved(string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseCloneQuery(new EntityId($operation))));
    }

    public function offeringReview(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfferingPlanReviewQuery($this->plan($request))));
    }

    public function offeringSave(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id("operation_id");
        $this->commands->execute(
            new SaveOfferingPlanCommand($operation, $this->plan($request), $f->text("revision", 64)),
        );
        return new JsonResponse($this->queries->execute(new OfferingPlanQuery($operation)), 201);
    }

    public function offeringPage(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new OfferingPlansQuery(FormInput::from($request)->optionalId("after"))),
        );
    }

    public function offeringSaved(string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfferingPlanQuery(new EntityId($operation))));
    }

    public function publicationSetup(string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfferingPublicationSetupQuery(new EntityId($operation))));
    }

    public function publicationReview(ServerRequest $request, string $operation): ResponseInterface
    {
        $versions = [];
        foreach ($this->list($request, "course_versions", 25) as $row) {
            if (!is_array($row) || array_is_list($row)) {
                throw new ValidationException([
                    ["field" => "course_versions", "message" => trans("Choose valid section definitions.")],
                ]);
            }
            $f = new FormInput($row);
            $section = $f->id("section_id");
            if (isset($versions[$section->value])) {
                throw new ValidationException([
                    ["field" => "course_versions", "message" => trans("Choose one definition per section.")],
                ]);
            }
            $versions[$section->value] = $f->id("version_id");
        }
        $dates = [];
        $body = $request->getParsedBody();
        if (is_array($body) && array_key_exists("section_dates", $body)) {
            foreach ($this->list($request, "section_dates", 25) as $row) {
                if (!is_array($row) || array_is_list($row)) {
                    throw new ValidationException([
                        ["field" => "section_dates", "message" => trans("Review valid section dates.")],
                    ]);
                }
                $f = new FormInput($row);
                $section = $f->id("section_id");
                if (isset($dates[$section->value])) {
                    throw new ValidationException([
                        ["field" => "section_dates", "message" => trans("Choose dates once per section.")],
                    ]);
                }
                $dates[$section->value] = [
                    "instruction_starts_on" => $f->text("instruction_starts_on", 10),
                    "instruction_ends_on" => $f->text("instruction_ends_on", 10),
                ];
            }
        }
        return new JsonResponse(
            $this->queries->execute(
                new OfferingPublicationReviewQuery(
                    new EntityId($operation),
                    $versions,
                    FormInput::from($request)->bodyText("reason"),
                    $dates,
                ),
            ),
        );
    }

    public function publish(#[\SensitiveParameter] ServerRequest $request, string $operation): ResponseInterface
    {
        $id = new EntityId($operation);
        $this->commands->execute(
            new PublishOfferingPlanCommand($id, FormInput::from($request)->text("review_token", 65536)),
        );
        return new JsonResponse($this->queries->execute(new OfferingPlanQuery($id)));
    }

    private function plan(ServerRequest $request): OfferingPlan
    {
        $term = FormInput::from($request)->id("term_id");
        $rows = $this->list($request, "sections", 25);
        $sections = [];
        foreach ($rows as $row) {
            if (!is_array($row) || array_is_list($row)) {
                throw new ValidationException([
                    ["field" => "sections", "message" => trans("Choose valid draft sections.")],
                ]);
            }
            $f = new FormInput($row);
            $sections[] = new DraftSection(
                $term,
                $f->id("id"),
                $f->id("course_id"),
                $f->optionalId("faculty_user_id"),
                $f->text("code", 80),
                $f->integer("capacity", 1, 100000),
                $f->requiredBoolean("web_registration"),
                new Money($f->integer("fee_minor", 0), $f->text("currency", 3)),
                DeliveryMode::parse($f->optionalText("delivery_mode", 24) ?? "unspecified"),
                $f->optionalInteger('minimum_enrollment') ?? 0,
            );
        }
        return DraftSection::plan($term, $sections);
    }

    /** @return list<mixed> */
    private function list(ServerRequest $request, string $field, int $maximum): array
    {
        $body = $request->getParsedBody();
        $rows = is_array($body) ? $body[$field] ?? null : null;
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > $maximum) {
            throw new ValidationException([
                ["field" => $field, "message" => trans("Choose a bounded list of records.")],
            ]);
        }
        return $rows;
    }
}
