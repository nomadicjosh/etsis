<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmAttendanceBudgetCommand;
use Domain\Aid\Query\AttendanceBudgetNeedChoicesQuery;
use Domain\Aid\Query\AttendanceBudgetQuery;
use Domain\Aid\Query\AttendanceBudgetReceiptQuery;
use Domain\Aid\Query\AttendanceBudgetsQuery;
use Domain\Aid\Query\AttendanceBudgetTermsQuery;
use Domain\Aid\Query\ConfirmedAttendanceBudgetQuery;
use Domain\Aid\Query\ReviewAttendanceBudgetQuery;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AttendanceBudgetController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
    public function index(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new AttendanceBudgetsQuery(
            $f->optionalId('account_id'),
            $f->optionalId('after'),
            'staff',
            $f->boolean('choices')
        )));
    }
    public function ownerIndex(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new AttendanceBudgetsQuery($f->id('account_id'), $f->optionalId('after'), 'owner', false)
        ));
    }
    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->json(['receipt' => $this->queries->execute(new AttendanceBudgetReceiptQuery(
            new EntityId($id),
            $input->optionalId('account_id'),
            $input->id('operation_id')
        ))]);
    }

    public function show(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new AttendanceBudgetQuery(new EntityId($id), 'staff')));
    }
    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new AttendanceBudgetQuery(new EntityId($id), 'owner')));
    }
    public function terms(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->queries->execute(
            new AttendanceBudgetTermsQuery(new FormInput($request->getQueryParams())->optionalId('after'))
        ));
    }
    public function needChoices(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new AttendanceBudgetNeedChoicesQuery(
            $f->id('account_id'),
            $f->text('kind', 12),
            $f->integer('year', 1900, 9998),
            $f->optionalId('after')
        )));
    }
    private function values(FormInput $f): array
    {
        $amounts = [];
        foreach ($f->items('costs', count(AttendanceCosts::COMPONENTS)) as $item) {
            $key = $item->text('component', 32);
            if (array_key_exists($key, $amounts)) {
                throw new \InvalidArgumentException();
            }
            $amounts[$key] = $item->integer('minor');
        }
        if ($f->optionalId('account_id') !== null) {
            return ['preset_id' => $f->id('preset_id')->value, 'costs' => $amounts,
                ...($f->boolean('need_removed') ? ['need_removed' => true] : []),
                ...($f->boolean('need_enabled') ? ['need_review' => [
                    'pursuit_id' => $f->id('pursuit_id')->value, 'source_id' => $f->id('source_id')->value,
                    'funding_program' => $f->text('funding_program', 24),
                    'assistance' => array_map(static fn(FormInput $a): array => [
                        'label' => $a->text('label', 120), 'minor' => $a->integer('minor', 0, 99999999),
                    ], $f->items('assistance', 40)),
                    'coa_reference' => $f->text('coa_reference', 100),
                    'assistance_reference' => $f->text('assistance_reference', 100),
                    'qualified' => $f->requiredBoolean('need_qualified'),
                ]] : []),
                'active' => $f->requiredBoolean('active'),
                    'adjustment_reference' => $f->optionalText('adjustment_reference', 100)];
        }
        return ['name' => $f->text('name', 120), 'year' => $f->integer('year'), 'term_id' => $f->id('term_id')->value,
            'currency' => $f->text('currency', 3), 'costs' => $amounts, 'active' => $f->requiredBoolean('active')];
    }
    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->queries->execute(new ReviewAttendanceBudgetQuery(
            $f->optionalId('id'),
            $f->integer('version'),
            $f->optionalId('account_id'),
            $this->values($f),
            $f->bodyText('reason')
        )));
    }
    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $args = [
            $f->id('id'),
            $f->integer('version'),
            $f->optionalId('account_id'),
            $this->values($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new ConfirmAttendanceBudgetCommand(...$args));
        return $this->json($this->queries->execute(new ConfirmedAttendanceBudgetQuery(...$args)));
    }
}
