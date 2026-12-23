<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\Command\ConfirmOpeningConversionCommand;
use Domain\Finance\Query\OpeningConversionReceiptQuery;
use Domain\Finance\Query\OpeningPositionOverviewQuery;
use Domain\Finance\Query\OpeningPositionsQuery;
use Domain\Finance\Query\ReviewOpeningActivationQuery;
use Domain\Finance\Query\ReviewOpeningPageQuery;
use Domain\Finance\Query\ReviewOpeningStartQuery;
use Domain\Finance\Query\ReviewOpeningTotalsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisOpeningPositionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function overview(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OpeningPositionOverviewQuery(
            new FormInput($request->getQueryParams())->text('currency', 3)
        )));
    }

    public function start(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $input = ['expected_accounts' => $f->integer('expected_accounts'), 'source_reviewed' => $f->boolean(
            'source_reviewed'
        )];
        foreach (['charge', 'payment', 'refund', 'counterpart'] as $key) {
            $input[$key] = $f->id($key)->value;
        }
        foreach (['timezone', 'receivable_code', 'period_label', 'reference'] as $key) {
            $input[$key] = $f->text($key, 80);
        }
        $input['receivable_title'] = $f->text('receivable_title');
        foreach (['posted_on', 'starts_on', 'ends_on'] as $key) {
            $input[$key] = $f->date($key)->format('Y-m-d');
        }
        foreach (['expected_debits', 'expected_credits'] as $key) {
            $input[$key] = $f->text($key, 30);
        }
        return new JsonResponse($this->queries->execute(
            new ReviewOpeningStartQuery($f->text('currency', 3), $input, $f->bodyText('reason'))
        ));
    }

    public function positions(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(
            new OpeningPositionsQuery($f->text('currency', 3), $f->optionalText('after', 26))
        ));
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewOpeningPageQuery(
            $f->text('currency', 3),
            $f->integer('size'),
            $f->bodyText('reason')
        )));
    }

    public function totals(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewOpeningTotalsQuery(
            $f->text('currency', 3),
            $f->text('expected_debits', 30),
            $f->text('expected_credits', 30),
            $f->text('reference', 80),
            $f->boolean('source_reviewed'),
            $f->bodyText('reason')
        )));
    }

    public function activate(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewOpeningActivationQuery(
            $f->text('currency', 3),
            $f->text('reconciliation', 262144),
            $f->bodyText('reason')
        )));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text('review_token', 262144);
        $this->commands->execute(new ConfirmOpeningConversionCommand($token));
        return new JsonResponse($this->queries->execute(new OpeningConversionReceiptQuery($token)));
    }
}
