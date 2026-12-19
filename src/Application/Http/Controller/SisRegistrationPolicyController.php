<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\SaveRegistrationSchedulePolicyCommand;
use Domain\Registration\Query\RegistrationSchedulePolicyQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRegistrationPolicyController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function current(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RegistrationSchedulePolicyQuery()));
    }

    public function save(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        $body = (array) $request->getParsedBody();
        $this->commands->execute(new SaveRegistrationSchedulePolicyCommand(
            $input->text("mode", 8),
            $input->integer("revision", 0, 2000000000),
            array_key_exists("coreq_revision", $body)
                ? [
                    "prior_completion" => $input->requiredBoolean("prior_completion"),
                    "drop_mode" => $input->text("drop_mode", 8),
                    "revision" => $input->integer("coreq_revision", 0, 2000000000),
                ]
                : null,
            array_key_exists("faculty_mode", $body) ? $input->text("faculty_mode", 8) : null,
        ));
        return new JsonResponse($this->queries->execute(new RegistrationSchedulePolicyQuery()));
    }
}
