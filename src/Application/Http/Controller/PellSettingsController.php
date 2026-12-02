<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\PellInstitutionSettingsService;
use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Aid\ValueObject\PellAwardYearCatalog;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellSettingsController
{
    public function __construct(
        private PellInstitutionSettingsService $service,
    ) {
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
            $this->service->show(
                $f->optionalInteger('year') ?? PellAwardYearCatalog::TARGET_YEAR,
                $f->optionalInteger("version"),
                $f->optionalInteger("before") ?? 65,
            ),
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
            $this->service->review(
                $f->integer("year", 2000, 2200),
                $f->integer("version", 0, 64),
                $this->input($f),
                $f->bodyText("reason"),
            ),
        );
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->service->confirm(
                $f->integer("year", 2000, 2200),
                $f->integer("version", 0, 64),
                $this->input($f),
                $f->bodyText("reason"),
                $f->id("operation_id"),
                $f->text("review_token", 50000),
            ),
        );
    }
}
