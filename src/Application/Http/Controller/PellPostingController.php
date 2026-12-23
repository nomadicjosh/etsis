<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Aid\PellCashForm;
use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellPostingCommand;
use Domain\Aid\Query\ConfirmedPellPostingQuery;
use Domain\Aid\Query\PellPostingCashContextQuery;
use Domain\Aid\Query\PellPostingContextQuery;
use Domain\Aid\Query\PellPostingCounterpartsQuery;
use Domain\Aid\Query\ReviewPellPostingQuery;
use Domain\Aid\ValueObject\PellFinancialActions;
use Domain\Finance\ValueObject\LedgerSchema;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellPostingController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private static function object(#[\SensitiveParameter] array $parent, string $key): array
    {
        $data = $parent[$key] ?? null;
        if (!is_array($data)) {
            throw new \InvalidArgumentException();
        }
        return $data;
    }

    private static function flags(#[\SensitiveParameter] array $raw, array $keys): array
    {
        return PellCashForm::flags($raw, $keys);
    }

    private function input(#[\SensitiveParameter] ServerRequest $request): array
    {
        $raw = $request->getParsedBody();
        if (!is_array($raw)) {
            throw new \InvalidArgumentException();
        }
        $f = new FormInput($raw);
        $noticeRaw = self::object($raw, 'notice');
        LedgerSchema::keys($noticeRaw, ['sent_at', 'sent_on', 'reference', 'award_minor', 'qualified']);
        $notice = new FormInput($noticeRaw);
        $cash = PellCashForm::cash(self::object($raw, 'cash'));
        return ['account_id' => $f->id('account_id')->value, 'source_id' => $f->id('source_id')->value,
            'amount_minor' => $f->integer('amount_minor', 1, 99999999),
            'counterpart_id' => $f->id('counterpart_id')->value,
            'notice' => ['sent_at' => $notice->optionalText('sent_at', 25), 'sent_on' => $notice->text('sent_on', 10),
                'reference' => $notice->text('reference', 200),
                'award_minor' => $notice->integer('award_minor', 1, 99999999),
                'qualified' => $notice->requiredBoolean('qualified')],
            'funding_reference' => $f->text('funding_reference', 200),
            'requirements_reference' => $f->text('requirements_reference', 200),
            'qualifications' => self::flags(self::object($raw, 'qualifications'), PellFinancialActions::QUALIFICATIONS),
            'cash' => $cash];
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewPellPostingQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            $f->integer('account_version', 1, 1999),
            $this->input($request),
            $f->bodyText('reason')
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse(
            $this->queries->execute(new PellPostingContextQuery($f->id('student_id'), $f->integer('year', 2000, 2200))),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function cashContext(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new PellPostingCashContextQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('source_id')
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function counterparts(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse(
            $this->queries->execute(new PellPostingCounterpartsQuery($f->id('student_id'), $f->optionalId('after'))),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $args = [
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            $f->integer('account_version', 1, 1999),
            $this->input($request),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new ConfirmPellPostingCommand(...$args));
        return new JsonResponse(
            $this->queries->execute(new ConfirmedPellPostingQuery(...$args)),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }
}
