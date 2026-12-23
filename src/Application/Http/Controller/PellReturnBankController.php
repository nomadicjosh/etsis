<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Aid\PellCashForm;
use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellReturnBankCommand;
use Domain\Aid\Query\PellReturnBankContextQuery;
use Domain\Aid\Query\PellReturnBankReceiptQuery;
use Domain\Aid\Query\ReviewPellReturnBankQuery;
use Domain\Aid\ValueObject\PellReturnBankRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellReturnBankController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private static function json(#[\SensitiveParameter] array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function input(#[\SensitiveParameter] ServerRequest $request): array
    {
        $raw = $request->getParsedBody();
        if (
            !is_array($raw) || !array_key_exists('attempt_id', $raw) ||
            !array_key_exists('account_version', $raw) || !array_key_exists('award_version', $raw) ||
            !is_array($raw['qualifications'] ?? null)
        ) {
            throw new \InvalidArgumentException();
        }
        $f = new FormInput($raw);
        $kind = $f->text('kind', 30);
        $input = ['kind' => $kind, 'return_id' => $f->id('return_id')->value,
            'attempt_id' => $raw['attempt_id'] === null ? null : $f->id('attempt_id')->value,
            'on' => $f->text('on', 10), 'reference' => $f->text('reference', 200),
            'qualifications' => PellCashForm::flags($raw['qualifications'], PellReturnBankRules::flags($kind))];
        if (PellReturnBankRules::financial($kind)) {
            if (
                !is_array($raw['allocations'] ?? null) || !array_is_list($raw['allocations']) ||
                count($raw['allocations']) > 128
            ) {
                throw new \InvalidArgumentException();
            }
            $input += ['amount_minor' => $f->integer('amount_minor', 1, 99999999),
                'asset_id' => $f->id('asset_id')->value,
                    'requirements_reference' => $f->text('requirements_reference', 200),
                'allocations' => []];
            foreach ($raw['allocations'] as $row) {
                if (!is_array($row)) {
                    throw new \InvalidArgumentException();
                }
                LedgerSchema::keys($row, ['credit_id', 'amount_minor',
                    ...($kind === 'return_bank_retry' ? ['recovery_id'] : [])]);
                $item = new FormInput($row);
                $input['allocations'][] = ['credit_id' => $item->id('credit_id')->value,
                    'amount_minor' => $item->integer('amount_minor', 1, 99999999),
                    ...($kind === 'return_bank_retry' ? ['recovery_id' => $item->id('recovery_id')->value] : [])];
            }
            if ($kind === 'return_bank_retry') {
                $input['transfer_reference'] = $f->text('transfer_reference', 200);
            } else {
                $input['method'] = $f->text('method', 30);
            }
        }
        return $input;
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $raw = $request->getQueryParams();
        $f = new FormInput($raw);
        return self::json($this->queries->execute(new PellReturnBankContextQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->id('return_id'),
            $f->text('kind', 30),
            ($raw['attempt_id'] ?? null) === null ? null : $f->id('attempt_id')
        )));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $input = $this->input($request);
        $raw = $request->getParsedBody();
        $f = FormInput::from($request);
        return self::json($this->queries->execute(new ReviewPellReturnBankQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $raw['account_version'] === null ? null : $f->integer('account_version', 1, 2000),
            $raw['award_version'] === null ? null : $f->integer('award_version', 1, 64),
            $input,
            $f->bodyText('reason')
        )));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $input = $this->input($request);
        $raw = $request->getParsedBody();
        $f = FormInput::from($request);
        $command = new ConfirmPellReturnBankCommand(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $raw['account_version'] === null ? null : $f->integer('account_version', 1, 2000),
            $raw['award_version'] === null ? null : $f->integer('award_version', 1, 64),
            $input,
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        );
        $this->commands->execute($command);
        return self::json($this->queries->execute(new PellReturnBankReceiptQuery(...get_object_vars($command))));
    }
}
