<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmFederalFileActionCommand;
use Domain\Aid\Command\PrepareFederalFileCommand;
use Domain\Aid\Command\StageFederalRequestCommand;
use Domain\Aid\Command\StageFederalResponseCommand;
use Domain\Aid\Query\ConfirmedFederalFileActionQuery;
use Domain\Aid\Query\FederalExchangeForAwardQuery;
use Domain\Aid\Query\FederalExchangeWorklistQuery;
use Domain\Aid\Query\FederalFileDownloadQuery;
use Domain\Aid\Query\FederalFileQuery;
use Domain\Aid\Query\FederalReportingWorklistQuery;
use Domain\Aid\Query\PreparedFederalFileQuery;
use Domain\Aid\Query\ReviewFederalFileActionQuery;
use Domain\Aid\Query\ReviewFederalPreparationQuery;
use Domain\Aid\Query\ReviewFederalResponseQuery;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UploadedFileInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class FederalExchangeController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private function json(#[\SensitiveParameter] array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, [
            "Cache-Control" => "private, no-store",
        ]);
    }

    public function forAward(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new FederalExchangeForAwardQuery(
                $f->id("student_id"),
                $f->integer("year", 2000, 2200),
            )),
        );
    }

    public function worklist(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new FederalExchangeWorklistQuery(
            $f->optionalInteger('year'),
            $f->text('filter', 12),
            $f->optionalId('after')
        )));
    }

    public function reportingWorklist(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new FederalReportingWorklistQuery(
            $f->optionalInteger('year'),
            $f->text('filter', 16),
            $f->optionalId('after')
        )));
    }

    public function show(ServerRequest $request, string $id): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(new FederalFileQuery(
                new EntityId($id),
                $f->optionalInteger("before") ?? 65,
            )),
        );
    }

    private function facts(#[\SensitiveParameter] FormInput $f): array
    {
        $purpose = $f->text('purpose', 20);
        if ($purpose === 'disbursement') {
            return \Application\Aid\PellDisbursementReportForm::facts($f);
        }
        $input = [
            'purpose' => $purpose,
            "source_id" => $f->id("source_id")->value,
            "enrollment_date" => $f->text("enrollment_date", 10),
            "student_eligibility_code" => $f->text(
                "student_eligibility_code",
                2,
            ),
            "verification_status" => $f->search("verification_status", 1),
            "reference" => $f->text("reference", 200),
        ];
        foreach (
            ["atb_administrator", "atb_test", "atb_state", "atb_completed_on"] as $key
        ) {
            $input[$key] = $f->optionalText(
                $key,
                $key === "atb_completed_on" ? 10 : 2,
            );
        }
        foreach (
            [
                "identity_qualified",
                "address_qualified",
                "origination_basis_qualified",
                "new_award_qualified",
                "qualified",
            ] as $key
        ) {
            $input[$key] = $f->requiredBoolean($key);
        }
        return $input;
    }

    public function reviewPrepare(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $args = [
            $f->id("student_id"),
            $f->integer("year", 2000, 2200),
            $f->integer("award_version", 1, 63),
            $this->facts($f),
            $f->bodyText("reason"),
            EntityId::generate(),
        ];
        $this->commands->execute(new StageFederalRequestCommand(...$args));
        return $this->json($this->queries->execute(new ReviewFederalPreparationQuery(...$args)));
    }

    public function confirmPrepare(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $args = [
            $f->id("student_id"),
            $f->integer("year", 2000, 2200),
            $f->integer("award_version", 1, 63),
            $this->facts($f),
            $f->bodyText("reason"),
            $f->id("file_id"),
            $f->text("document_id", 30),
            $f->id("operation_id"),
            $f->text("review_token", 8192),
        ];
        $this->commands->execute(new PrepareFederalFileCommand(...$args));
        return $this->json($this->queries->execute(new PreparedFederalFileQuery(...$args)));
    }

    private function responseFacts(FormInput $f): array
    {
        return [
            "received_on" => $f->text("received_on", 10),
            "reference" => $f->text("reference", 200),
            "source_qualified" => $f->requiredBoolean("source_qualified"),
            "qualified" => $f->requiredBoolean("qualified"),
        ];
    }

    private function input(#[\SensitiveParameter] FormInput $f): array
    {
        $kind = $f->text("kind", 24);
        $input = ["kind" => $kind];
        if (in_array($kind, ["response", "web_response"], true)) {
            return $input + ['file_id' => $f->id('file_id')->value] + $this->responseFacts($f);
        }
        $input["qualified"] = $f->requiredBoolean("qualified");
        if ($kind === "handoff") {
            return $input;
        }
        $input["reference"] = $f->text("reference", 200);
        if (in_array($kind, ['reconcile_web', 'reconcile_correction'], true)) {
            $ids = [];
            foreach ($f->requiredValues('credit_ids', 63) as $id) {
                if (!is_string($id)) {
                    throw new \InvalidArgumentException();
                }
                $ids[] = new EntityId($id)->value;
            }
            $input += $kind === 'reconcile_correction'
            ? ['source_kind' => $f->text('source_kind', 6), 'response_id' => $f->id('response_id')->value]
            : ['web_id' => $f->id('web_id')->value];
            $input += [
                'previous_id' => $f->requiredNullableId('previous_id')?->value,
                'credit_ids' => $ids, 'last_school_sequence' => $f->integer('last_school_sequence', 0, 65)];
            foreach (
                ($kind === 'reconcile_correction'
                ? \Domain\Aid\ValueObject\PellCorrectionReconciliationRules::FLAGS
                : \Domain\Aid\ValueObject\PellWebReconciliationRules::FLAGS) as $flag
            ) {
                $input[$flag] = $f->requiredBoolean($flag);
            }
            return $input;
        }
        if ($kind === 'resolve_rejection') {
            foreach (\Domain\Aid\ValueObject\PellOriginationRejectionRules::FLAGS as $flag) {
                $input[$flag] = $f->requiredBoolean($flag);
            }
            return $input;
        }
        if ($kind === 'resolve_retry') {
            return $input + ['accepted_id' => $f->id('accepted_id')->value,
                'source_qualified' => $f->requiredBoolean('source_qualified'),
                'inventory_qualified' => $f->requiredBoolean('inventory_qualified'),
                'retry_qualified' => $f->requiredBoolean('retry_qualified')];
        }
        if ($kind === "transfer") {
            return $input + ["occurred_on" => $f->text("occurred_on", 10)];
        }
        if ($kind === "release") {
            return $input + [
                "not_transmitted_qualified" => $f->requiredBoolean(
                    "not_transmitted_qualified",
                ),
                "copies_controlled_qualified" => $f->requiredBoolean(
                    "copies_controlled_qualified",
                ),
            ];
        }
        throw new \InvalidArgumentException();
    }

    public function review(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return $this->json(
            $this->queries->execute(new ReviewFederalFileActionQuery(
                new EntityId($id),
                $f->integer("version", 1, 63),
                $this->input($f),
                $f->bodyText("reason"),
            )),
        );
    }

    public function confirm(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $args = [
            new EntityId($id),
            $f->integer("version", 1, 63),
            $this->input($f),
            $f->bodyText("reason"),
            $f->id("operation_id"),
            $f->text("review_token", 8192),
        ];
        $this->commands->execute(new ConfirmFederalFileActionCommand(...$args));
        return $this->json($this->queries->execute(new ConfirmedFederalFileActionQuery(...$args)));
    }

    public function reviewWebResponse(
        #[\SensitiveParameter] ServerRequest $request,
        string $id
    ): ResponseInterface {
        return $this->uploadResponse($request, $id, true);
    }

    public function reviewResponse(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
    ): ResponseInterface {
        return $this->uploadResponse($request, $id, false);
    }

    private function uploadResponse(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        bool $web
    ): ResponseInterface {
        $f = FormInput::from($request);
        $uploads = $request->getUploadedFiles();
        $file = $uploads["response"] ?? null;
        if (
            count($uploads) !== 1 ||
            !($file instanceof UploadedFileInterface) ||
            $file->getError() !== UPLOAD_ERR_OK ||
            ($file->getSize() ?? 1) < 1 ||
            ($file->getSize() ?? 1) > FederalFile::MAX_BYTES
        ) {
            throw self::uploadError();
        }
        $stream = $file->getStream();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $bytes = "";
        while (!$stream->eof() && strlen($bytes) <= FederalFile::MAX_BYTES) {
            $part = $stream->read(
                min(65536, FederalFile::MAX_BYTES + 1 - strlen($bytes)),
            );
            if ($part === "") {
                if ($stream->eof()) {
                    break;
                }
                throw self::uploadError();
            }
            $bytes .= $part;
        }
        if (
            $bytes === "" ||
            strlen($bytes) > FederalFile::MAX_BYTES ||
            ($file->getSize() !== null && strlen($bytes) !== $file->getSize())
        ) {
            throw self::uploadError();
        }
        $record = new EntityId($id);
        $version = $f->integer("version", 1, 63);
        $facts = $this->responseFacts($f);
        $reason = $f->bodyText("reason");
        $response = EntityId::generate();
        $this->commands->execute(new StageFederalResponseCommand($record, $version, $bytes, $facts, $web, $response));
        return $this->json($this->queries->execute(
            new ReviewFederalResponseQuery($record, $version, $facts, $reason, $web, $response),
        ));
    }

    private static function uploadError(): ValidationException
    {
        return new ValidationException([
            [
                "field" => "response",
                "message" => trans(
                    "Choose one actual COD XML response within the two MiB allowance.",
                ),
            ],
        ]);
    }

    public function download(string $id): ResponseInterface
    {
        $file = $this->queries->execute(new FederalFileDownloadQuery(new EntityId($id)));
        $body = new Stream("php://temp", "wb+");
        $body->write($file->bytes());
        $body->rewind();
        return new Response($body, 200, [
            "Cache-Control" => "private, no-store",
            "Content-Type" => "application/xml; charset=UTF-8",
            "Content-Length" => (string) strlen($file->bytes()),
            "Content-Disposition" =>
                'attachment; filename="CRPG27IN-' . $file->id->value . '.xml"',
            "X-Content-Type-Options" => "nosniff",
            "Content-Security-Policy" => "sandbox; default-src 'none'",
            "Referrer-Policy" => "no-referrer",
        ]);
    }
}
