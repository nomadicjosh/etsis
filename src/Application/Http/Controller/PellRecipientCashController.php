<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Aid\PellCashForm;
use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellCashOutcomeCommand;
use Domain\Aid\Command\ConfirmPellRecipientCashCommand;
use Domain\Aid\Query\PellCashAssetsQuery;
use Domain\Aid\Query\PellCashOutcomeReceiptQuery;
use Domain\Aid\Query\PellCashReissueContextQuery;
use Domain\Aid\Query\PellRecipientCashContextQuery;
use Domain\Aid\Query\PellRecipientCashQuery;
use Domain\Aid\Query\PellRecipientCashReceiptQuery;
use Domain\Aid\Query\ReviewPellCashOutcomeQuery;
use Domain\Aid\Query\ReviewPellRecipientCashQuery;
use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellCashReissueRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellRecipientCashController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private static function json(#[\SensitiveParameter] array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function record(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return self::json($this->queries->execute(new PellRecipientCashQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $mode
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
        return self::json($this->queries->execute(new PellRecipientCashContextQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->optionalId('source_id')
        )));
    }

    public function assets(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return self::json($this->queries->execute(new PellCashAssetsQuery(
            $f->id('student_id'),
            $f->optionalId('after')
        )));
    }

    private function input(#[\SensitiveParameter] ServerRequest $request, bool $reissue = false): array
    {
        $raw = $request->getParsedBody();
        if (
            !is_array($raw) ||
            !is_array($raw['cash'] ?? null) ||
            !is_array($raw['qualifications'] ?? null) ||
            !is_array($raw['allocations'] ?? null) ||
            !array_is_list($raw['allocations']) ||
                count($raw['allocations']) > 1000
        ) {
            throw new \InvalidArgumentException();
        }
        $f = new FormInput($raw);
        return [
            'reissue' => $reissue ? $this->reissue($raw) : null,
            'source_id' => $f->id('source_id')->value,
            'amount_minor' => $f->integer('amount_minor', 1, Money::MAX_MINOR),
            'method' => $f->text('method', 20),
            'asset_id' => $f->id('asset_id')->value,
            'reference' => $f->text('reference', 200),
            'requirements_reference' => $f->text('requirements_reference', 200),
            'qualifications' => PellCashForm::flags($raw['qualifications'], PellCashPaymentRules::QUALIFICATIONS),
            'cash' => PellCashForm::cash($raw['cash']),
            'allocations' => PellCashForm::allocations($raw['allocations']),
        ];
    }

    private function reissue(#[\SensitiveParameter] array $raw): array
    {
        if (!is_array($raw['reissue'] ?? null) || !is_array($raw['reissue']['qualifications'] ?? null)) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($raw['reissue'], ['payment_id', 'version', 'qualifications']);
        $f = new FormInput($raw['reissue']);
        return ['payment_id' => $f->id('payment_id')->value, 'version' => $f->integer('version', 1, 31),
            'qualifications' => PellCashForm::flags(
                $raw['reissue']['qualifications'],
                PellCashReissueRules::QUALIFICATIONS
            )];
    }

    public function reissueContext(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return self::json($this->queries->execute(new PellCashReissueContextQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id')
        )));
    }

    public function reviewReissue(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->queries->execute(new ReviewPellRecipientCashQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            $f->integer('account_version', 1, 1999),
            $this->input($request, true),
            $f->bodyText('reason')
        )));
    }

    public function confirmReissue(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $command = new ConfirmPellRecipientCashCommand(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            $f->integer('account_version', 1, 1999),
            $this->input($request, true),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        );
        $this->commands->execute($command);
        return self::json($this->queries->execute(new PellRecipientCashReceiptQuery(...get_object_vars($command))));
    }

    private function action(#[\SensitiveParameter] ServerRequest $request): array
    {
        $raw = $request->getParsedBody();
        if (!is_array($raw) || !is_array($raw['action'] ?? null)) {
            throw new \InvalidArgumentException();
        }
        $raw = $raw['action'];
        LedgerSchema::keys($raw, ['kind', 'on', 'reference', 'qualified']);
        $f = new FormInput($raw);
        return ['kind' => $f->text('kind', 20), 'on' => $f->text('on', 10),
            'reference' => $f->text('reference', 200), 'qualified' => $f->requiredBoolean('qualified')];
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->queries->execute(new ReviewPellRecipientCashQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            $f->integer('account_version', 1, 1999),
            $this->input($request),
            $f->bodyText('reason')
        )));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $command = new ConfirmPellRecipientCashCommand(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            $f->integer('account_version', 1, 1999),
            $this->input($request),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        );
        $this->commands->execute($command);
        return self::json($this->queries->execute(new PellRecipientCashReceiptQuery(...get_object_vars($command))));
    }

    public function reviewOutcome(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->queries->execute(new ReviewPellCashOutcomeQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $this->action($request),
            $f->bodyText('reason')
        )));
    }

    public function confirmOutcome(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $command = new ConfirmPellCashOutcomeCommand(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $this->action($request),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        );
        $this->commands->execute($command);
        return self::json($this->queries->execute(new PellCashOutcomeReceiptQuery(...get_object_vars($command))));
    }
}
