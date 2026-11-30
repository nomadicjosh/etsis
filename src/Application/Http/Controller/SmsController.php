<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Communications\Service\SmsPreferencesService;
use Domain\Communications\Service\SmsSettingsService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SmsController
{
    public function __construct(
        private SmsPreferencesService $preferences,
        private SmsSettingsService $settings,
        private \Domain\Communications\Service\CampaignService $campaigns,
    ) {
    }

    public function preferences(?string $id = null): ResponseInterface
    {
        return new JsonResponse($this->preferences->view($id === null
            ? $this->preferences->currentPerson() : new EntityId($id)));
    }

    public function savePreferences(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = $id === null ? $this->preferences->currentPerson() : new EntityId($id);
        $version = $form->integer('version', 0, 2147483646);
        $result = match ($form->text('action', 10)) {
            'start' => $this->preferences->start($person, $version, $form->text('phone', 16),
                $form->requiredBoolean('requested')),
            'confirm' => $this->preferences->confirm($person, $version, $form->text('code', 10),
                $form->requiredBoolean('consent')),
            'stop' => $this->preferences->stop($person, $version),
            default => throw new \InvalidArgumentException(\Codefy\Framework\Helpers\trans(
                'Choose a mobile consent action.'
            )),
        };
        return new JsonResponse($result);
    }

    public function settings(): ResponseInterface
    {
        return new JsonResponse($this->settings->view());
    }

    public function composer(): ResponseInterface
    {
        return new JsonResponse($this->campaigns->smsPolicy());
    }

    public function reviewSettings(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $input = $request->getParsedBody();
        return new JsonResponse($this->settings->review(
            is_array($input) ? $input : [],
            $form->integer('version', 0, 2147483646),
            $form->requiredBoolean('qualified')
        ));
    }

    public function confirmSettings(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->settings->confirm(FormInput::from($request)->text('review_token', 32768)));
    }
}
