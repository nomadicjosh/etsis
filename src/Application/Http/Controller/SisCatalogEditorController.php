<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\AcademicCalendar\Command\SaveAcademicTermCommand;
use Domain\AcademicCalendar\Query\AcademicTermQuery;
use Domain\AcademicCalendar\ValueObject\AcademicTerm;
use Domain\Catalog\Command\SaveCatalogCourseCommand;
use Domain\Catalog\Command\SaveCatalogProgramCommand;
use Domain\Catalog\Command\SaveCatalogSectionCommand;
use Domain\Catalog\Query\CatalogRecordQuery;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Enum\DeliveryMode;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisCatalogEditorController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function show(string $kind, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                $kind === "terms"
                    ? new AcademicTermQuery(new EntityId($id))
                    : new CatalogRecordQuery($kind, new EntityId($id)),
            ),
        );
    }

    public function save(ServerRequest $request, string $kind, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $key = new EntityId($id);
        $revision = $f->text("revision", 64);
        if ($kind === "sections") {
            // Check access to the recorded section before reading the submitted fields, as before.
            $this->queries->execute(new CatalogRecordQuery($kind, $key));
        }
        $command = match ($kind) {
            "courses" => new SaveCatalogCourseCommand(
                $key,
                $f->text("code", 80),
                $f->text("title"),
                $f->integer("credits_milli", 0, 999999),
                $f->boolean("active"),
                $revision,
            ),
            "programs" => new SaveCatalogProgramCommand($key, $f->text("code", 80), $f->text("title"), $revision),
            "terms" => new SaveAcademicTermCommand(
                $key,
                $f->optionalId("academic_year_id"),
                new AcademicTerm(
                    $f->text("code", 22),
                    $f->text("name", 120),
                    $f->text("kind", 24),
                    $f->text("starts_on", 10),
                    $f->text("ends_on", 10),
                    $f->text("add_drop_ends_on", 10),
                ),
                $revision,
            ),
            "sections" => new SaveCatalogSectionCommand(
                $key,
                $f->optionalId("faculty_user_id"),
                $f->text("code", 80),
                $f->integer("capacity", 1, 100000),
                $f->boolean("active"),
                $f->boolean("web_registration"),
                new Money($f->integer("fee_minor"), $f->text("currency", 3)),
                DeliveryMode::parse($f->optionalText("delivery_mode", 24) ?? "unspecified"),
                $f->optionalInteger('minimum_enrollment') ?? 0,
                $revision,
            ),
            default => throw new InvalidArgumentException(trans("Unknown catalog record.")),
        };
        $this->commands->execute($command);
        return new JsonResponse(["status" => "saved"]);
    }
}
