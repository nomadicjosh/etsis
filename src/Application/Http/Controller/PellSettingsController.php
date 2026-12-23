<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellSettingsCommand;
use Domain\Aid\Query\ConfirmedPellSettingsQuery;
use Domain\Aid\Query\PellSettingsQuery;
use Domain\Aid\Query\ReviewPellSettingsQuery;
use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Aid\ValueObject\PellAwardYearCatalog;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellSettingsController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, [
            "Cache-Control" => "private, no-store",
        ]);
    }

    public function show(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new PellSettingsQuery(
                $f->optionalInteger('year') ?? PellAwardYearCatalog::TARGET_YEAR,
                $f->optionalInteger("version"),
                $f->optionalInteger("before") ?? 65,
            )),
        );
    }

    private function input(FormInput $f): array
    {
        $settings = ["year" => $f->integer("year", 2000, 2200)];
        foreach (
            array_diff(PellAwardRules::INSTITUTION, ["year", "publication"]) as $key
        ) {
            $settings[$key] = $f->text(
                $key,
                $key === "participation_reference" ? 200 : 32,
            );
        }
        return [
            "settings" => $settings,
            "enabled" => $f->requiredBoolean("enabled"),
            "qualified" => $f->requiredBoolean("qualified"),
        ];
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(new ReviewPellSettingsQuery(
                $f->integer("year", 2000, 2200),
                $f->integer("version", 0, 64),
                $this->input($f),
                $f->bodyText("reason"),
            )),
        );
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $args = [
            $f->integer("year", 2000, 2200),
            $f->integer("version", 0, 64),
            $this->input($f),
            $f->bodyText("reason"),
            $f->id("operation_id"),
            $f->text("review_token", 50000),
        ];
        $this->commands->execute(new ConfirmPellSettingsCommand(...$args));
        return $this->json($this->queries->execute(new ConfirmedPellSettingsQuery(...$args)));
    }
}
