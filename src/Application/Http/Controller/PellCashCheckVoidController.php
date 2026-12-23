<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Aid\PellCashForm;
use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellCashRecoveryCommand;
use Domain\Aid\Query\PellCashRecoveryContextQuery;
use Domain\Aid\Query\PellCashRecoveryReceiptQuery;
use Domain\Aid\Query\ReviewPellCashRecoveryQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellCashCheckVoidController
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
        if (!is_array($raw)) {
            throw new \InvalidArgumentException();
        }
        return PellCashForm::recovery($raw, 'void_check');
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return self::json($this->queries->execute(new PellCashRecoveryContextQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            'void_check'
        )));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->queries->execute(new ReviewPellCashRecoveryQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $f->integer('account_version', 1, 1999),
            $this->input($request),
            $f->bodyText('reason'),
            'void_check'
        )));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $command = new ConfirmPellCashRecoveryCommand(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $f->integer('account_version', 1, 1999),
            $this->input($request),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
            'void_check'
        );
        $this->commands->execute($command);
        return self::json($this->queries->execute(new PellCashRecoveryReceiptQuery(...get_object_vars($command))));
    }
}
