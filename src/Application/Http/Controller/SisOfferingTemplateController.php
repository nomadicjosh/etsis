<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\ChangeOfferingTemplateStatusCommand;
use Domain\Catalog\Command\SaveOfferingTemplateCommand;
use Domain\Catalog\Query\OfferingTemplateHistoryQuery;
use Domain\Catalog\Query\OfferingTemplatePreparationQuery;
use Domain\Catalog\Query\OfferingTemplateQuery;
use Domain\Catalog\Query\OfferingTemplateReceiptQuery;
use Domain\Catalog\Query\OfferingTemplateReviewQuery;
use Domain\Catalog\Query\OfferingTemplatesQuery;
use Domain\Catalog\ValueObject\OfferingRecipe;
use Domain\Catalog\ValueObject\SectionBlueprint;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Enum\DeliveryMode;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisOfferingTemplateController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }
    public function page(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new OfferingTemplatesQuery(
                    $f->optionalBoolean("active"),
                    $f->search("search", 80),
                    $f->optionalId("after"),
                ),
            ),
        );
    }
    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OfferingTemplateQuery(new EntityId($id))));
    }
    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new OfferingTemplateReviewQuery(
                    $f->optionalId("template_id"),
                    $f->integer("version", -1),
                    $f->text("name", 120),
                    $this->recipe($request),
                ),
            ),
        );
    }
    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $template = new EntityId($id);
        $operation = $f->id("operation_id");
        $this->commands->execute(
            new SaveOfferingTemplateCommand(
                $template,
                $operation,
                $f->integer("version", -1),
                $f->text("name", 120),
                $this->recipe($request),
                $f->text("revision", 64),
            ),
        );
        return new JsonResponse($this->queries->execute(new OfferingTemplateReceiptQuery($template, $operation)));
    }
    public function prepare(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new OfferingTemplatePreparationQuery(new EntityId($id), $f->integer("version"), $f->id("term_id")),
            ),
        );
    }
    public function status(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $template = new EntityId($id);
        $operation = $f->id("operation_id");
        $this->commands->execute(
            new ChangeOfferingTemplateStatusCommand(
                $template,
                $operation,
                $f->integer("version"),
                $f->requiredBoolean("active"),
                $f->bodyText("note"),
            ),
        );
        return new JsonResponse($this->queries->execute(new OfferingTemplateReceiptQuery($template, $operation)));
    }
    public function receipt(string $id, string $operation): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new OfferingTemplateReceiptQuery(new EntityId($id), new EntityId($operation))),
        );
    }
    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new OfferingTemplateHistoryQuery(
                    new EntityId($id),
                    FormInput::from($request)->optionalInteger("after_version") ?? -1,
                ),
            ),
        );
    }
    private function recipe(ServerRequest $request): OfferingRecipe
    {
        $body = $request->getParsedBody();
        $rows = is_array($body) ? $body["sections"] ?? null : null;
        if (!is_array($rows) || !array_is_list($rows) || count($rows) < 1 || count($rows) > 25) {
            throw new ValidationException([
                ["field" => "sections", "message" => trans("Provide 1–25 reusable section defaults.")],
            ]);
        }
        $sections = [];
        foreach ($rows as $row) {
            if (
                !is_array($row) ||
                array_is_list($row) ||
                array_diff(array_keys($row), [
                    "course_id",
                    "code",
                    "capacity",
                    "faculty_user_id",
                    "fee_minor",
                    "currency",
                    "delivery_mode",
                    "web_registration",
                    "minimum_enrollment",
                ]) !== []
            ) {
                throw new ValidationException([
                    [
                        "field" => "sections",
                        "message" => trans(
                            "Use section defaults without source section, term, booking or student identities.",
                        ),
                    ],
                ]);
            }
            $f = new FormInput($row);
            $sections[] = new SectionBlueprint(
                $f->id("course_id"),
                $f->text("code", 80),
                $f->integer("capacity", 1, 100000),
                $f->optionalId("faculty_user_id"),
                new Money($f->integer("fee_minor"), $f->text("currency", 3)),
                DeliveryMode::parse($f->text("delivery_mode", 24)),
                $f->requiredBoolean("web_registration"),
                $f->optionalInteger("minimum_enrollment") ?? 0,
            );
        }
        return new OfferingRecipe(...$sections);
    }
}
