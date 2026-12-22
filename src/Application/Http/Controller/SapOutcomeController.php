<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\RecordSapOutcomeCommand;
use Domain\Aid\Query\RecordedSapOutcomeQuery;
use Domain\Aid\Query\ReviewSapOutcomeQuery;
use Domain\Aid\Query\SapOutcomeQuery;
use Domain\Aid\Query\SapOutcomeReceiptQuery;
use Domain\Aid\Query\SapOutcomesQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SapOutcomeController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function listing(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new SapOutcomesQuery($f->id('student_id'), $f->optionalId('after'), $mode),
        ));
    }

    public function index(ServerRequest $request): ResponseInterface
    {
        return $this->listing($request, 'staff');
    }

    public function ownerIndex(ServerRequest $request): ResponseInterface
    {
        return $this->listing($request, 'owner');
    }

    public function show(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new SapOutcomeQuery(new EntityId($id))));
    }

    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new SapOutcomeQuery(new EntityId($id), 'owner')));
    }

    private function values(FormInput $f): array
    {
        $kind = $f->text('kind', 20);
        if ($kind === 'appeal_submitted') {
            return [
                'kind' => $kind,
                'notice_id' => $f->id('notice_id')->value,
                'purpose' => $f->text('purpose', 20),
                'why_failed' => $f->bodyText('why_failed'),
                'what_changed' => $f->bodyText('what_changed'),
            ];
        }
        if (in_array($kind, ['appeal_withdrawn', 'plan_agreed'], true)) {
            return [
                'kind' => $kind,
                'appeal_id' => $f->id('appeal_id')->value,
                'notice_id' => $f->id('notice_id')->value,
                ...($kind === 'plan_agreed' ? ['accept' => $f->requiredBoolean('accept')] : []),
            ];
        }
        if ($kind === 'appeal_decided') {
            $recovery = $f->optionalText('recovery', 20);
            return [
                'kind' => $kind,
                'appeal_id' => $f->id('appeal_id')->value,
                'occurred_on' => $f->text('occurred_on', 10),
                'approved' => $f->requiredBoolean('approved'),
                'recovery' => $recovery,
                'feasible' => $f->requiredBoolean('feasible'),
                'reference' => $f->text('reference', 100),
                'message' => $f->bodyText('message'),
                'plan' => $recovery === 'academic_plan' ? [
                    'terms' => $f->bodyText('plan_terms'),
                    'finish_on' => $f->text('finish_on', 10),
                    'finish_kind' => $f->text('finish_kind', 20),
                ] : null,
            ];
        }
        if ($kind === 'appeal_voided') {
            return [
                'kind' => $kind,
                'appeal_id' => $f->id('appeal_id')->value,
                'occurred_on' => $f->text('occurred_on', 10),
                'message' => $f->bodyText('message'),
            ];
        }
        if ($kind === 'plan_reviewed') {
            return [
                'kind' => $kind,
                'appeal_id' => $f->id('appeal_id')->value,
                'plan_version' => $f->integer('plan_version'),
                'assessment_id' => $f->id('assessment_id')->value,
                'period_id' => $f->optionalId('period_id')?->value,
                'complete' => $f->requiredBoolean('complete'),
                'conditions_met' => $f->requiredBoolean('conditions_met'),
                'reference' => $f->text('reference', 100),
                'message' => $f->bodyText('message'),
                'occurred_on' => $f->text('occurred_on', 10),
                'periods_reviewed' => $f->requiredBoolean('periods_reviewed'),
            ];
        }
        if ($kind === 'decision') {
            return [
                'kind' => $kind,
                'assessment_id' => $f->id('assessment_id')->value,
                'period_id' => $f->id('period_id')->value,
                'warning' => $f->requiredBoolean('warning'),
                'prior_status' => $f->optionalText('prior_status', 20),
                'prior_reference' => $f->optionalText('prior_reference', 100),
                'periods_reviewed' => $f->requiredBoolean('periods_reviewed'),
                'occurred_on' => $f->text('occurred_on', 10),
            ];
        }
        $input = ['kind' => $kind, 'notice_id' => $f->id('notice_id')->value];
        if ($kind !== 'acknowledgment') {
            $input['occurred_on'] = $f->text('occurred_on', 10);
        }
        if ($kind === 'delivery') {
            $input += [
                'channel' => $f->text('channel', 20),
                'reference' => $f->text('reference', 100),
                'matches_notice' => $f->requiredBoolean('matches_notice'),
            ];
        }
        if ($kind === 'delivery_voided') {
            $input['receipt_version'] = $f->integer('receipt_version', 1, 128);
        }
        return $input;
    }

    private function reviewed(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->queries->execute(new ReviewSapOutcomeQuery(
            $f->optionalId('id'),
            $f->integer('version'),
            $f->id('student_id'),
            $this->values($f),
            $f->bodyText('reason'),
            $mode
        )));
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        return $this->reviewed($request, 'staff');
    }

    public function ownerReview(ServerRequest $request): ResponseInterface
    {
        return $this->reviewed($request, 'owner');
    }

    private function confirmed(ServerRequest $request, string $mode, bool $readOnly = false): ResponseInterface
    {
        $f = FormInput::from($request);
        $values = [
            $f->id('id'),
            $f->integer('version'),
            $f->id('student_id'),
            $this->values($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
            $mode,
        ];
        if ($readOnly) {
            return $this->json($this->queries->execute(new SapOutcomeReceiptQuery(...$values)));
        }
        $this->commands->execute(new RecordSapOutcomeCommand(...$values));
        return $this->json($this->queries->execute(new RecordedSapOutcomeQuery(...$values)));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        return $this->confirmed($request, 'staff');
    }

    public function ownerConfirm(ServerRequest $request): ResponseInterface
    {
        return $this->confirmed($request, 'owner');
    }

    public function receipt(ServerRequest $request): ResponseInterface
    {
        return $this->confirmed($request, 'staff', readOnly: true);
    }

    public function ownerReceipt(ServerRequest $request): ResponseInterface
    {
        return $this->confirmed($request, 'owner', readOnly: true);
    }
}
