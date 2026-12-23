<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Aid\PellCashForm;
use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellPaidAllocationCommand;
use Domain\Aid\Query\ConfirmedPellPaidAllocationQuery;
use Domain\Aid\Query\PellPaidAllocationContextQuery;
use Domain\Aid\Query\ReviewPellPaidAllocationQuery;
use Domain\Aid\ValueObject\PellPaidAllocationRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellPaidAllocationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private static function json(#[\SensitiveParameter] array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private static function input(#[\SensitiveParameter] ServerRequest $request): array
    {
        $raw = $request->getParsedBody();
        if (!is_array($raw) || !is_array($raw['external'] ?? null) || !is_array($raw['periods'] ?? null)) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($raw['external'], PellPaidAllocationRules::EXTERNAL);
        $f = new FormInput($raw);
        $e = new FormInput($raw['external']);
        $input = ['context_id' => $f->id('context_id')->value, 'source_token' => $f->text('source_token', 4096),
            'revision_id' => $f->id('revision_id')->value, 'effective_on' => $f->date('effective_on')->format('Y-m-d'),
            'reference' => $f->text('reference', 200), 'periods' => [],
            'external' => ['observed_on' => $e->date('observed_on')->format('Y-m-d'),
                'annual_scope' => $e->text('annual_scope', 100), 'lifetime_scope' => $e->text('lifetime_scope', 100),
                'annual_used_units' => $e->integer('annual_used_units', 0, 1500000000),
                'lifetime_used_units' => $e->integer('lifetime_used_units', 0, 6000000000),
                'annual_limit_percent' => $e->integer('annual_limit_percent', 100, 150),
                'year_round_qualified' => $e->requiredBoolean('year_round_qualified'),
                'rounding' => $e->text('rounding', 30), 'reference' => $e->text('reference', 200)]];
        foreach ($f->requiredValues('periods', 6) as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException();
            }
            LedgerSchema::keys($row, ['case_id', 'amount_minor']);
            $p = new FormInput($row);
            $input['periods'][] = ['case_id' => $p->id('case_id')->value,
                'amount_minor' => $p->integer('amount_minor', 0, 99999999)];
        }
        return $input + PellCashForm::flags(
            array_intersect_key($raw, array_flip(PellPaidAllocationRules::FLAGS)),
            PellPaidAllocationRules::FLAGS
        );
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return self::json($this->queries->execute(
            new PellPaidAllocationContextQuery($f->id('student_id'), $f->integer('year', 2000, 2200))
        ));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->queries->execute(new ReviewPellPaidAllocationQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            self::input($request),
            $f->bodyText('reason')
        )));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $args = [
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            self::input($request),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new ConfirmPellPaidAllocationCommand(...$args));
        return self::json($this->queries->execute(new ConfirmedPellPaidAllocationQuery(...$args)));
    }
}
