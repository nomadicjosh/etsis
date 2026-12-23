<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellOverpaymentCommand;
use Domain\Aid\Query\ConfirmedPellOverpaymentQuery;
use Domain\Aid\Query\PellOverpaymentContextQuery;
use Domain\Aid\Query\PellOverpaymentProcedureContextQuery;
use Domain\Aid\Query\PellOverpaymentQuery;
use Domain\Aid\Query\ReviewPellOverpaymentQuery;
use Domain\Aid\ValueObject\PellOverpaymentNotices;
use Domain\Aid\ValueObject\PellOverpaymentRules;
use Domain\Aid\ValueObject\PellRepaymentEvidence;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellOverpaymentController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function record(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new PellOverpaymentQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $mode,
            $f->optionalInteger('version')
        )));
    }

    public function show(ServerRequest $request): ResponseInterface
    {
        return $this->record($request, 'staff');
    }

    public function ownerShow(ServerRequest $request): ResponseInterface
    {
        return $this->record($request, 'owner');
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new PellOverpaymentContextQuery($f->id('student_id'), $f->integer('year', 2000, 2200))
        ));
    }

    private function input(FormInput $f): array
    {
        $kind = $f->text('kind', 20);
        if (in_array($kind, PellRepaymentEvidence::KINDS, true)) {
            $input = [];
            foreach (PellRepaymentEvidence::fields($kind) as $key) {
                $input[$key] = match ($key) {
                    'qualified', 'scope_qualified', 'agreement_qualified', 'balance_qualified',
                    'settled_qualified' => $f->requiredBoolean($key),
                    'id', 'plan_id', 'receipt_id' => $f->id($key)->value,
                    'replaces_id' => $f->requiredNullableId($key)?->value,
                    'principal_minor', 'amount_minor' => $f->integer($key, 1, 11999999880),
                    'schedule' => $this->schedule($f),
                    default => $f->text($key, 200),
                };
            }
            return $input;
        }
        if (in_array($kind, PellOverpaymentNotices::KINDS, true)) {
            $input = [];
            foreach (PellOverpaymentNotices::fields($kind) as $key) {
                $input[$key] = match ($key) {
                    'qualified', 'content_qualified', 'information_qualified' => $f->requiredBoolean($key),
                    'id', 'notice_id', 'objection_id' => $f->id($key)->value,
                    default => $f->text($key, 200),
                };
            }
            return $input;
        }
        if ($kind === 'withdraw') {
            return ['kind' => $kind, 'qualified' => $f->requiredBoolean('qualified')];
        }
        $input = ['kind' => $kind, 'reference' => $f->text('reference', 200)];
        foreach (array_diff(PellOverpaymentRules::INPUTS, ['reference']) as $flag) {
            $input[$flag] = $f->requiredBoolean($flag);
        }
        return $input;
    }

    private function schedule(FormInput $f): array
    {
        $rows = json_decode($f->bodyText('schedule'), true, 8);
        if (!is_array($rows) || !array_is_list($rows) || count($rows) < 1 || count($rows) > 24) {
            throw new \InvalidArgumentException();
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException();
            }
        }
        return array_map(static function (array $row): array {
            \Domain\Finance\ValueObject\LedgerSchema::keys($row, ['due_on', 'amount_minor']);
            $item = new FormInput($row);
            return ['due_on' => $item->text('due_on', 10),
                'amount_minor' => $item->integer('amount_minor', 1, 11999999880)];
        }, $rows);
    }

    public function procedureContext(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new PellOverpaymentProcedureContextQuery($f->id('student_id'), $f->integer('year', 2000, 2200))
        ));
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->queries->execute(new ReviewPellOverpaymentQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 0, 64),
            $this->input($f),
            $f->bodyText('reason')
        )));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $args = [
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 0, 64),
            $this->input($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 50000),
        ];
        $this->commands->execute(new ConfirmPellOverpaymentCommand(...$args));
        return $this->json($this->queries->execute(new ConfirmedPellOverpaymentQuery(...$args)));
    }
}
