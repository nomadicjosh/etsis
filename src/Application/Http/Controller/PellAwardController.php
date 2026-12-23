<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellAwardCommand;
use Domain\Aid\Query\ConfirmedPellAwardQuery;
use Domain\Aid\Query\PellAwardContextQuery;
use Domain\Aid\Query\PellAwardQuery;
use Domain\Aid\Query\ReviewPellAwardQuery;
use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellAwardController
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

    private function record(
        ServerRequest $request,
        string $mode,
    ): ResponseInterface {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new PellAwardQuery(
                $f->id("student_id"),
                $f->integer("year", 2000, 2200),
                $mode,
                $f->optionalInteger("version"),
                $f->optionalInteger("before") ?? 65,
            )),
        );
    }

    public function show(ServerRequest $request): ResponseInterface
    {
        return $this->record($request, "staff");
    }

    public function ownerShow(ServerRequest $request): ResponseInterface
    {
        return $this->record($request, "owner");
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new PellAwardContextQuery(
                $f->id("student_id"),
                $f->integer("year", 2000, 2200),
            )),
        );
    }

    private function input(FormInput $f): array
    {
        $kind = $f->text("kind", 20);
        if ($kind === "cancel") {
            return [
                "kind" => $kind,
                "qualified" => $f->requiredBoolean("qualified"),
            ];
        }
        $periods = json_decode($f->bodyText("periods"), true, 8);
        if (
            !is_array($periods) ||
            !array_is_list($periods) ||
            count($periods) < 1 ||
            count($periods) > 6
        ) {
            throw new \InvalidArgumentException();
        }
        foreach ($periods as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException();
            }
        }
        $periods = array_map(static function (array $row): array {
            LedgerSchema::keys($row, ["id", "version", "amount_minor"]);
            $item = new FormInput($row);
            return [
                "id" => $item->id("id")->value,
                "version" => $item->integer("version", 1, 64),
                "amount_minor" => $item->integer("amount_minor", 1, 99999999),
            ];
        }, $periods);
        $input = [
            "kind" => $kind,
            "periods" => $periods,
            "reference" => $f->text("reference", 200),
        ];
        foreach (
            array_diff(PellAwardRules::INPUTS, ["kind", "periods", "reference"]) as $flag
        ) {
            $input[$flag] = $f->requiredBoolean($flag);
        }
        return $input;
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(new ReviewPellAwardQuery(
                $f->id("student_id"),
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
            $f->id("student_id"),
            $f->integer("year", 2000, 2200),
            $f->integer("version", 0, 64),
            $this->input($f),
            $f->bodyText("reason"),
            $f->id("operation_id"),
            $f->text("review_token", 50000),
        ];
        $this->commands->execute(new ConfirmPellAwardCommand(...$args));
        return $this->json($this->queries->execute(new ConfirmedPellAwardQuery(...$args)));
    }
}
