<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Communications\Command\ConfirmSmsSettingsCommand;
use Domain\Communications\Command\ConfirmSmsVerificationCommand;
use Domain\Communications\Command\StartSmsVerificationCommand;
use Domain\Communications\Command\StopSmsConsentCommand;
use Domain\Communications\Query\ReviewSmsSettingsQuery;
use Domain\Communications\Query\SmsComposerPolicyQuery;
use Domain\Communications\Query\SmsOwnerQuery;
use Domain\Communications\Query\SmsPreferencesQuery;
use Domain\Communications\Query\SmsSettingsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SmsController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function preferences(?string $id = null): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SmsPreferencesQuery($this->person($id))));
    }

    public function savePreferences(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = $this->person($id);
        $version = $form->integer('version', 0, 2147483646);
        $this->commands->execute(match ($form->text('action', 10)) {
            'start' => new StartSmsVerificationCommand($person, $version, $form->text('phone', 16),
                $form->requiredBoolean('requested')),
            'confirm' => new ConfirmSmsVerificationCommand($person, $version, $form->text('code', 10),
                $form->requiredBoolean('consent')),
            'stop' => new StopSmsConsentCommand($person, $version),
            default => throw new \InvalidArgumentException(\Codefy\Framework\Helpers\trans(
                'Choose a mobile consent action.'
            )),
        });
        return new JsonResponse($this->queries->execute(new SmsPreferencesQuery($person)));
    }

    public function settings(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SmsSettingsQuery()));
    }

    public function composer(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SmsComposerPolicyQuery()));
    }

    public function reviewSettings(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $input = $request->getParsedBody();
        return new JsonResponse($this->queries->execute(new ReviewSmsSettingsQuery(
            is_array($input) ? $input : [],
            $form->integer('version', 0, 2147483646),
            $form->requiredBoolean('qualified')
        )));
    }

    public function confirmSettings(ServerRequest $request): ResponseInterface
    {
        $this->commands->execute(
            new ConfirmSmsSettingsCommand(FormInput::from($request)->text('review_token', 32768)),
        );
        return new JsonResponse($this->queries->execute(new SmsSettingsQuery()));
    }

    private function person(?string $id): EntityId
    {
        return $id === null ? $this->queries->execute(new SmsOwnerQuery()) : new EntityId($id);
    }
}
