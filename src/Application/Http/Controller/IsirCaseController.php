<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\RecordIsirCaseActionCommand;
use Domain\Aid\Query\IsirCaseQuery;
use Domain\Aid\Query\IsirCaseReceiptQuery;
use Domain\Aid\Query\RecordedIsirCaseActionQuery;
use Domain\Aid\Query\ReviewIsirCaseActionQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class IsirCaseController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
    public function show(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new IsirCaseQuery(new EntityId($id))));
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->json(['receipt' => $this->queries->execute(new IsirCaseReceiptQuery(
            new EntityId($id),
            FormInput::from($request)->id('operation_id')
        ))]);
    }
    private function values(FormInput $f, string $action): array
    {
        return match ($action) {
            'verification_excluded' => ['ground' => $f->text('ground', 32),
                'acted_on' => $f->date('acted_on')->format('Y-m-d'), 'reference' => $f->text('reference', 100),
                'facts' => $f->requiredValues('facts', 6),
                'external_transaction' => $f->optionalInteger('external_transaction')],
            'exclusion_voided' => ['exclusion_id' => $f->id('exclusion_id')->value,
                'acted_on' => $f->date('acted_on')->format('Y-m-d'), 'reference' => $f->text('reference', 100)],
            'conflict_opened' => ['acted_on' => $f->date('acted_on')->format('Y-m-d'),
                'reference' => $f->text('reference', 100), 'title' => $f->text('title', 120),
                ...(!$f->has('affected_years') ? [] :
                    ['affected_years' => $f->requiredValues('affected_years', 20)])],
            'conflict_decided' => ['acted_on' => $f->date('acted_on')->format('Y-m-d'),
                'reference' => $f->text('reference', 100), 'issue_id' => $f->id('issue_id')->value,
                'decision' => $f->text('decision', 20),
                ...($f->optionalInteger('review_year') === null ? [] : ['review_year' => $f->integer('review_year')])],
            'conflict_year_added' => ['acted_on' => $f->date('acted_on')->format('Y-m-d'),
                'reference' => $f->text('reference', 100), 'issue_id' => $f->id('issue_id')->value,
                'review_year' => $f->integer('review_year')],
            'source_clearance' => ['acted_on' => $f->date('acted_on')->format('Y-m-d'),
                'reference' => $f->text('reference', 100), 'c_resolved' => $f->requiredBoolean('c_resolved')],
            'verification_request' => ['request_id' => $f->optionalId('request_id')?->value,
                'identity_requested' => $f->requiredBoolean('identity_requested'),
                'requested_on' => $f->date('requested_on')->format('Y-m-d'), 'reference' => $f->text('reference', 100)],
            'verification_void' => ['request_id' => $f->id('request_id')->value,
                'voided_on' => $f->date('voided_on')->format('Y-m-d')],
            'verification_result' => ['reviewed_on' => $f->date('reviewed_on')->format('Y-m-d'),
                'reference' => $f->text('reference', 100),
                'financial_complete' => $f->requiredBoolean('financial_complete'),
                'existing_evidence' => $f->requiredBoolean('existing_evidence'),
                'identity_code' => $f->optionalInteger('identity_code'),
                'aware_on' => $f->optionalDate('aware_on')?->format('Y-m-d')],
            'verification_report' => ['result_id' => $f->id('result_id')->value,
                'reported_on' => $f->date('reported_on')->format('Y-m-d'), 'reference' => $f->text('reference', 100)],
            default => throw new \InvalidArgumentException(),
        };
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $action = $f->text('action', 32);
        return $this->json($this->queries->execute(new ReviewIsirCaseActionQuery(
            new EntityId($id),
            $f->integer('version'),
            $action,
            $this->values($f, $action),
            $f->bodyText('reason'),
            $f->boolean('confirmed')
        )));
    }
    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $action = $f->text('action', 32);
        $values = [
            new EntityId($id),
            $f->integer('version'),
            $action,
            $this->values($f, $action),
            $f->bodyText('reason'),
            $f->boolean('confirmed'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new RecordIsirCaseActionCommand(...$values));
        return $this->json($this->queries->execute(new RecordedIsirCaseActionQuery(...$values)));
    }
}
