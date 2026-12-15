<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\TextResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class EnrollmentAgreementController
{
    public function __construct(private EnrollmentAgreementService $service)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function templates(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->service->templates(new FormInput($request->getQueryParams())->optionalId('after')));
    }

    public function template(string $id): ResponseInterface
    {
        return $this->json($this->service->template(new EntityId($id)));
    }

    public function terms(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->service->terms(new FormInput($request->getQueryParams())->optionalId('after')));
    }

    public function listing(ServerRequest $request, string $student): ResponseInterface
    {
        return $this->json($this->service->listing(new EntityId($student), after:
            new FormInput($request->getQueryParams())->optionalId('after')));
    }

    public function ownerListing(ServerRequest $request, string $student): ResponseInterface
    {
        return $this->json($this->service->listing(
            new EntityId($student),
            'owner',
            new FormInput($request->getQueryParams())->optionalId('after')
        ));
    }

    public function ownerHome(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->service->ownerHome(new FormInput($request->getQueryParams())->optionalId('after')));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id)));
    }

    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id), 'owner'));
    }

    private function reviewFor(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body['input'] ?? null)) {
            throw new \InvalidArgumentException(trans('Review complete agreement inputs.'));
        }
        return $this->json($this->service->review(
            $f->text('action', 12),
            $f->optionalId('id'),
            $f->integer('version'),
            $body['input'],
            $mode === 'owner' ? null : $f->bodyText('reason'),
            $mode
        ));
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        return $this->reviewFor($request, 'staff');
    }

    public function ownerReview(ServerRequest $request): ResponseInterface
    {
        return $this->reviewFor($request, 'owner');
    }

    private function receiptFor(ServerRequest $request, string $mode, ?string $student = null): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->json(['receipt' => $this->service->findReceipt(
            $input->id('operation_id'),
            $mode,
            $student === null ? null : new EntityId($student),
            $input->optionalText('request_hash', 64),
        )]);
    }

    public function templateReceipt(ServerRequest $request): ResponseInterface
    {
        return $this->receiptFor($request, 'staff');
    }

    public function receipt(ServerRequest $request, string $student): ResponseInterface
    {
        return $this->receiptFor($request, 'staff', $student);
    }

    public function ownerReceipt(ServerRequest $request, string $student): ResponseInterface
    {
        return $this->receiptFor($request, 'owner', $student);
    }

    private function confirmFor(ServerRequest $request, string $mode): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body['command'] ?? null)) {
            throw new \InvalidArgumentException(trans('Review this agreement decision again.'));
        }
        return $this->json($this->service->confirm($body['command'], $mode));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        return $this->confirmFor($request, 'staff');
    }

    public function ownerConfirm(ServerRequest $request): ResponseInterface
    {
        return $this->confirmFor($request, 'owner');
    }

    private function copyFor(string $id, string $kind, string $mode): ResponseInterface
    {
        $key = new EntityId($id);
        $bytes = $this->service->copy($key, $kind, $mode);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="enrollment-agreement-' . $key->value . '.' . $kind . '"',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox"];
        return $kind === 'html' ? new HtmlResponse($bytes, 200, $headers)
        : new TextResponse($bytes, 200, ['Content-Type' => 'application/pdf'] + $headers);
    }

    public function copy(string $id, string $kind): ResponseInterface
    {
        return $this->copyFor($id, $kind, 'staff');
    }

    public function ownerCopy(string $id, string $kind): ResponseInterface
    {
        return $this->copyFor($id, $kind, 'owner');
    }
}
