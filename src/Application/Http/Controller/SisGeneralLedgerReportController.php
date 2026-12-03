<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Finance\Service\GeneralLedgerReportService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisGeneralLedgerReportController
{
    public function __construct(private GeneralLedgerReportService $service)
    {
    }

    public function summary(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->summary(
            $f->text('currency', 3),
            $f->date('starts_on')->format('Y-m-d'),
            $f->date('ends_on')->format('Y-m-d'),
            $f->optionalText('report_token', 8192),
            $f->has('offset') ? $f->integer('offset') : 0,
        ), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function detail(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->detail(
            $f->text('report_token', 8192),
            $f->id('account_id'),
            $f->has('offset') ? $f->integer('offset') : 0,
        ), headers: ['Cache-Control' => 'private, no-store']);
    }
}
