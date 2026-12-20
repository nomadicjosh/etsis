<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\Query\GeneralLedgerDetailQuery;
use Domain\Finance\Query\GeneralLedgerSummaryQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisGeneralLedgerReportController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function summary(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new GeneralLedgerSummaryQuery(
            $f->text('currency', 3),
            $f->date('starts_on')->format('Y-m-d'),
            $f->date('ends_on')->format('Y-m-d'),
            $f->optionalText('report_token', 8192),
            $f->has('offset') ? $f->integer('offset') : 0,
        )), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function detail(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new GeneralLedgerDetailQuery(
            $f->text('report_token', 8192),
            $f->id('account_id'),
            $f->has('offset') ? $f->integer('offset') : 0,
        )), headers: ['Cache-Control' => 'private, no-store']);
    }
}
