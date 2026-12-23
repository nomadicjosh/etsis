<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Aid\PellCashForm;
use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmPellReturnCodCommand;
use Domain\Aid\Query\PellReturnCodContextQuery;
use Domain\Aid\Query\PellReturnCodReceiptQuery;
use Domain\Aid\Query\ReviewPellReturnCodQuery;
use Domain\Aid\ValueObject\PellReturnCodRules;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellReturnCodController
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
        if (!is_array($raw) || !is_array($raw['qualifications'] ?? null)) {
            throw new \InvalidArgumentException();
        }
        $f = FormInput::from($request);
        $reports = [];
        foreach ($f->requiredValues('report_ids', 20) as $id) {
            if (!is_string($id)) {
                throw new \InvalidArgumentException();
            }
            $reports[] = new \Domain\Shared\ValueObject\EntityId($id)->value;
        }
        return ['return_id' => $f->id('return_id')->value, 'report_ids' => $reports,
            'reference' => $f->text('reference', 200),
            'qualifications' => PellCashForm::flags($raw['qualifications'], PellReturnCodRules::FLAGS)];
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return self::json($this->queries->execute(new PellReturnCodContextQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->id('return_id')
        )));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->queries->execute(new ReviewPellReturnCodQuery(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $f->integer('account_version', 1, 2000),
            $f->integer('award_version', 1, 64),
            self::input($request),
            $f->bodyText('reason')
        )));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $command = new ConfirmPellReturnCodCommand(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->id('payment_id'),
            $f->integer('version', 1, 31),
            $f->integer('account_version', 1, 2000),
            $f->integer('award_version', 1, 64),
            self::input($request),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        );
        $this->commands->execute($command);
        return self::json($this->queries->execute(new PellReturnCodReceiptQuery(...get_object_vars($command))));
    }
}
