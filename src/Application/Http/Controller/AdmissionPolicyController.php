<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\ChangeAdmissionPolicyCommand;
use Domain\Admissions\Query\AdmissionPolicyQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionPolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function current(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionPolicyQuery()));
    }

    /** Returns the changed policy area, read back after the change. */
    public function save(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $area = $f->text('area', 20);
        $this->commands->execute(new ChangeAdmissionPolicyCommand(
            $area,
            match ($area) {
                'offers' => $f->requiredBoolean('require_acceptance'),
                'checklist' => $f->requiredBoolean('required'),
                default => $f->text('mode', 20),
            },
            $f->integer('revision'),
        ));
        return new JsonResponse($this->queries->execute(new AdmissionPolicyQuery())[$area]);
    }
}
