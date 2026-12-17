<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptFulfillmentService;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisTranscriptFulfillmentController
{
    public function __construct(
        private TranscriptFulfillmentService $service,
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
        return new JsonResponse($this->service->unofficialChoices(
            new EntityId($id),
            $staff,
            $this->ceu($request),
            $this->assignments($request, true)
        ));
    }

    private function ceu(ServerRequest $request): bool
    {
        $purpose = (new FormInput($request->getQueryParams()))->optionalText('purpose', 30) ?? 'academic';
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
        $bytes = $this->service->unofficial(
            new EntityId($id),
            $staff,
            $this->ceu($request),
            $f->optionalText('layout_code', 40),
            $format === 'pdf',
            $f->optionalId('calculation_profile_id'),
            $this->assignments($request, true)
        );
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
        return new JsonResponse($this->service->current(new EntityId($id)));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->review(
            new EntityId($id),
            $f->optionalText('layout_code', 40),
            $f->optionalId('calculation_profile_id'),
            $this->assignments($request)
        ));
    }

    public function preview(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new HtmlResponse($this->service->preview(
            new EntityId($id),
            $f->id('operation_id'),
            $f->text('revision', 64),
            $f->text('review_token', 8192),
            $f->optionalText('layout_code', 40),
            $f->optionalId('calculation_profile_id'),
            $this->assignments($request)
        ), 200, [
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
        return new JsonResponse(
            $this->service->prepare(
                new EntityId($id),
                $f->id("operation_id"),
                $f->text("revision", 64),
                $f->requiredBoolean("release_reviewed"),
                $f->optionalText("review_token", 8192) ?? "",
                $f->optionalText('layout_code', 40),
                $this->confirmation($request),
                $f->optionalId('calculation_profile_id'),
                $this->assignments($request),
            ),
            201,
        );
    }

    public function show(string $id, string $document): ResponseInterface
    {
        return new JsonResponse(
            $this->service->view(new EntityId($id), new EntityId($document)),
        );
    }

    public function html(string $id, string $document): ResponseInterface
    {
        return new HtmlResponse(
            $this->service->html(new EntityId($id), new EntityId($document)),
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
        $bytes = $this->service->pdf(
            new EntityId($id),
            new EntityId($document),
        );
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
            $this->service->reviewDelivery(
                new EntityId($id),
                new EntityId($document),
                $f->integer("version"),
                $f->instant("delivered_at"),
                $f->bodyText("evidence"),
                $this->confirmation($request),
            ),
        );
    }

    public function deliver(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $document,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->deliver(
                new EntityId($id),
                new EntityId($document),
                $f->id("operation_id"),
                $f->integer("version"),
                $f->instant("delivered_at"),
                $f->bodyText("evidence"),
                $f->optionalText("review_token", 8192) ?? "",
                $this->confirmation($request),
            ),
        );
    }
    public function deliveryReceipt(
        ServerRequest $request,
        string $id,
        string $document,
        string $operation,
    ): ResponseInterface {
        return new JsonResponse(
            $this->service->deliveryReceipt(new EntityId($id), new EntityId($document), new EntityId($operation)),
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
