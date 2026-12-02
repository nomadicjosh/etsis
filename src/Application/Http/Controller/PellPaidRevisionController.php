<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\PellPaidRevisionService;
use Domain\Aid\ValueObject\PellPaidRevisionRules;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellPaidRevisionController
{
    public function __construct(private PellPaidRevisionService $service)
    {
    }

    private static function json(#[\SensitiveParameter] array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private static function input(#[\SensitiveParameter] FormInput $f): array
    {
        $input = ['context_id' => $f->id('context_id')->value, 'source_token' => $f->text('source_token', 4096),
            'effective_on' => $f->date('effective_on')->format('Y-m-d'), 'reference' => $f->text('reference', 200)];
        foreach (PellPaidRevisionRules::FLAGS as $flag) {
            $input[$flag] = $f->requiredBoolean($flag);
        }
        return $input;
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return self::json($this->service->context($f->id('student_id'), $f->integer('year', 2000, 2200)));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->service->review(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            self::input($f),
            $f->bodyText('reason')
        ));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return self::json($this->service->confirm(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 1, 63),
            self::input($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        ));
    }
}
