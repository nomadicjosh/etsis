<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Command\PrepareTranscriptDocumentCommand;
use Domain\Transcript\Command\RecordTranscriptDeliveryCommand;
use Domain\Transcript\Query\PreparedTranscriptQuery;
use Domain\Transcript\Query\PreviewTranscriptQuery;
use Domain\Transcript\Query\RecordedTranscriptDeliveryQuery;
use Domain\Transcript\Query\ReviewTranscriptDeliveryQuery;
use Domain\Transcript\Query\ReviewTranscriptPreparationQuery;
use Domain\Transcript\Query\TranscriptDeliveryReceiptQuery;
use Domain\Transcript\Query\TranscriptDocumentHtmlQuery;
use Domain\Transcript\Query\TranscriptDocumentPdfQuery;
use Domain\Transcript\Query\TranscriptDocumentQuery;
use Domain\Transcript\Query\TranscriptFulfillmentQuery;
use Domain\Transcript\Query\UnofficialTranscriptChoicesQuery;
use Domain\Transcript\Query\UnofficialTranscriptQuery;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisTranscriptFulfillmentController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function unofficialChoices(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->readUnofficialChoices($request, $id, staff: true);
    }

    public function ownerUnofficialChoices(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->readUnofficialChoices($request, $id, staff: false);
    }

    private function readUnofficialChoices(ServerRequest $request, string $id, bool $staff): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new UnofficialTranscriptChoicesQuery(
            new EntityId($id),
            $staff,
            $this->ceu($request),
            $this->assignments($request, true)
        )));
    }

    private function ceu(ServerRequest $request): bool
    {
        $purpose = new FormInput($request->getQueryParams())->optionalText('purpose', 30) ?? 'academic';
        if (!in_array($purpose, ['academic', 'continuing_education'], true)) {
            throw new \InvalidArgumentException(
                \Codefy\Framework\Helpers\trans('Choose an academic or CEU transcript.'),
            );
        }
        return $purpose === 'continuing_education';
    }

    public function unofficial(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->readUnofficial($request, $id, staff: true);
    }

    public function ownerUnofficial(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->readUnofficial($request, $id, staff: false);
    }

    private function readUnofficial(ServerRequest $request, string $id, bool $staff): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $format = $f->optionalText('format', 4) ?? 'html';
        if (!in_array($format, ['html', 'pdf'], true)) {
            throw new \InvalidArgumentException(\Codefy\Framework\Helpers\trans('Choose HTML or PDF.'));
        }
        $bytes = $this->queries->execute(new UnofficialTranscriptQuery(
            new EntityId($id),
            $staff,
            $this->ceu($request),
            $format === 'pdf',
            $f->optionalText('layout_code', 40),
            $f->optionalId('calculation_profile_id'),
            $this->assignments($request, true)
        ));
        if ($format === 'html') {
            return new HtmlResponse($bytes, 200, ['Content-Security-Policy' =>
                "sandbox; default-src 'none'; style-src 'unsafe-inline'; "
                . "base-uri 'none'; frame-ancestors 'none'; form-action 'none'"]);
        }
        $response = new Response('php://memory', 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="unofficial-transcript.pdf"']);
        $response->getBody()->write($bytes);
        $response->getBody()->rewind();
        return $response;
    }

    public function current(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptFulfillmentQuery(new EntityId($id))));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewTranscriptPreparationQuery(
            new EntityId($id),
            $f->optionalText('layout_code', 40),
            $f->optionalId('calculation_profile_id'),
            $this->assignments($request)
        )));
    }

    public function preview(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new HtmlResponse($this->queries->execute(new PreviewTranscriptQuery(
            new EntityId($id),
            $f->id('operation_id'),
            $f->text('revision', 64),
            $f->text('review_token', 8192),
            $f->optionalText('layout_code', 40),
            $f->optionalId('calculation_profile_id'),
            $this->assignments($request)
        )), 200, [
                'Cache-Control' => 'private, no-store',
                'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; "
                    . "base-uri 'none'; form-action 'none'",
                'X-Content-Type-Options' => 'nosniff',
            ]);
    }

    public function prepare(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $requestId = new EntityId($id);
        $operation = $f->id("operation_id");
        $revision = $f->text("revision", 64);
        $reviewed = $f->requiredBoolean("release_reviewed");
        $token = $f->optionalText("review_token", 8192) ?? "";
        $layout = $f->optionalText('layout_code', 40);
        $release = $this->confirmation($request);
        $profile = $f->optionalId('calculation_profile_id');
        $assignments = $this->assignments($request);
        $holdRelease = $this->holdRelease($request);
        $this->commands->execute(new PrepareTranscriptDocumentCommand(
            $requestId,
            $operation,
            $revision,
            $reviewed,
            $token,
            $layout,
            $release,
            $profile,
            $assignments,
            $holdRelease,
        ));
        return new JsonResponse(
            $this->queries->execute(new PreparedTranscriptQuery(
                $requestId,
                $operation,
                $revision,
                $layout,
                $release,
                $profile,
                $assignments,
                $holdRelease,
            )),
            201,
        );
    }

    public function show(string $id, string $document): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new TranscriptDocumentQuery(new EntityId($id), new EntityId($document))),
        );
    }

    public function html(string $id, string $document): ResponseInterface
    {
        return new HtmlResponse(
            $this->queries->execute(new TranscriptDocumentHtmlQuery(new EntityId($id), new EntityId($document))),
            200,
            [
                "Content-Security-Policy" =>
                    "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; " .
                    "frame-ancestors 'none'; form-action 'none'",
                "X-Content-Type-Options" => "nosniff",
            ],
        );
    }

    public function pdf(string $id, string $document): ResponseInterface
    {
        $bytes = $this->queries->execute(new TranscriptDocumentPdfQuery(new EntityId($id), new EntityId($document)));
        $response = new Response("php://memory", 200, [
            "Content-Type" => "application/pdf",
            "Content-Disposition" =>
                'attachment; filename="transcript-' .
                new EntityId($document)->value .
                '.pdf"',
            "X-Content-Type-Options" => "nosniff",
        ]);
        $response->getBody()->write($bytes);
        $response->getBody()->rewind();
        return $response;
    }

    public function reviewDelivery(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $document,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ReviewTranscriptDeliveryQuery(
                new EntityId($id),
                new EntityId($document),
                $f->integer("version"),
                $f->instant("delivered_at"),
                $f->bodyText("evidence"),
                $this->confirmation($request),
                $this->holdRelease($request),
            )),
        );
    }

    public function deliver(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $document,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $requestId = new EntityId($id);
        $documentId = new EntityId($document);
        $operation = $f->id("operation_id");
        $version = $f->integer("version");
        $deliveredAt = $f->instant("delivered_at");
        $evidence = $f->bodyText("evidence");
        $token = $f->optionalText("review_token", 8192) ?? "";
        $release = $this->confirmation($request);
        $holdRelease = $this->holdRelease($request);
        $this->commands->execute(new RecordTranscriptDeliveryCommand(
            $requestId,
            $documentId,
            $operation,
            $version,
            $deliveredAt,
            $evidence,
            $token,
            $release,
            $holdRelease,
        ));
        return new JsonResponse($this->queries->execute(new RecordedTranscriptDeliveryQuery(
            $requestId,
            $documentId,
            $operation,
            $version,
            $deliveredAt,
            $evidence,
            $release,
            $holdRelease,
        )));
    }

    public function deliveryReceipt(
        ServerRequest $request,
        string $id,
        string $document,
        string $operation,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(
                new TranscriptDeliveryReceiptQuery(
                    new EntityId($id),
                    new EntityId($document),
                    new EntityId($operation),
                ),
            ),
        );
    }

    private function assignments(ServerRequest $request, bool $query = false): array
    {
        $data = $query ? $request->getQueryParams() : $request->getParsedBody();
        $ids = is_array($data) && array_key_exists('assignment_ids', $data) ? $data['assignment_ids'] : [];
        if (!is_array($ids) || (is_array($data) && array_key_exists('assignment_id', $data))) {
            throw new \Domain\Shared\Exception\ValidationException([['field' => 'assignment_ids', 'message' =>
                \Codefy\Framework\Helpers\trans('Choose a list of program pursuits, or choose all academic work.')]]);
        }
        return \Domain\Transcript\ValueObject\TranscriptPursuitSelection::ids($ids);
    }

    /** An optional reason to release a held official transcript; blank means no release. */
    private function holdRelease(#[\SensitiveParameter] ServerRequest $request): ?TranscriptHoldRelease
    {
        $body = $request->getParsedBody();
        $value = is_array($body) ? ($body['hold_release_reason'] ?? null) : null;
        if ($value !== null && !is_string($value)) {
            throw new \InvalidArgumentException('Give the hold release reason as text.');
        }
        return TranscriptHoldRelease::from($value);
    }

    private function confirmation(#[\SensitiveParameter] ServerRequest $request): ?TranscriptReleaseConfirmation
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            throw new \InvalidArgumentException('A parsed form body is required.');
        }
        if (!array_key_exists('release_confirmation', $body)) {
            return null;
        }
        if (!is_array($body['release_confirmation'])) {
            throw new \InvalidArgumentException('Review the institutional release checks.');
        }
        return TranscriptReleaseConfirmation::fromArray($body['release_confirmation']);
    }
}
