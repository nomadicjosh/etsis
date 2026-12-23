<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Aid\PellCashForm;
use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellCashProgramReturnCommand;
use Domain\Aid\Query\PellCashProgramReturnContextQuery;
use Domain\Aid\Query\PellCashProgramReturnReceiptQuery;
use Domain\Aid\Query\ReviewPellCashProgramReturnQuery;
use Domain\Aid\ValueObject\PellCashProgramReturnRules;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellCashProgramReturnController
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
        if (!is_array($raw) || !array_key_exists('settled_on', $raw)) {
            throw new \InvalidArgumentException();
        }
        foreach (['qualifications', 'cash', 'allocations', 'credit_allocations'] as $key) {
            if (!is_array($raw[$key] ?? null)) {
                throw new \InvalidArgumentException();
            }
        }
        $f = new FormInput($raw);
        return ['amount_minor' => $f->integer('amount_minor', 1, 99999999), 'on' => $f->text('on', 10),
            'settled_on' => $raw['settled_on'] === null ? null : $f->text('settled_on', 10),
            'reference' => $f->text('reference', 200), 'transfer_reference' => $f->text('transfer_reference', 200),
            'grant_reference' => $f->text('grant_reference', 200), 'asset_id' => $f->id('asset_id')->value,
            'requirements_reference' => $f->text('requirements_reference', 200),
            'qualifications' => PellCashForm::flags($raw['qualifications'], PellCashProgramReturnRules::QUALIFICATIONS),
            'cash' => PellCashForm::cash($raw['cash']), 'allocations' => PellCashForm::allocations($raw['allocations']),
            'credit_allocations' => PellCashForm::allocations($raw['credit_allocations'])];
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return self::json($this->queries->execute(new PellCashProgramReturnContextQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id')
        )));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->queries->execute(new ReviewPellCashProgramReturnQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $f->integer('account_version', 1, 1999),
            $f->integer('award_version', 1, 64),
            $this->input($request),
            $f->bodyText('reason')
        )));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $command = new ConfirmPellCashProgramReturnCommand(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $f->integer('account_version', 1, 1999),
            $f->integer('award_version', 1, 64),
            $this->input($request),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        );
        $this->commands->execute($command);
        return self::json($this->queries->execute(new PellCashProgramReturnReceiptQuery(...get_object_vars($command))));
    }
}
