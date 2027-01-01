<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Workspace\Command\SaveInstitutionProfileCommand;
use Domain\Workspace\Command\SaveMoodlePrivacySettingCommand;
use Domain\Workspace\Query\InstitutionProfileQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class InstitutionProfileController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(): ResponseInterface
    {
        return $this->respond($this->queries->execute(new InstitutionProfileQuery()));
    }

    public function save(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        if (!$form->has('name')) {
            throw new \InvalidArgumentException('An institution name field is required.');
        }
        // An empty name clears the setting; the domain value object applies the single-line and length rules.
        $this->commands->execute(new SaveInstitutionProfileCommand(
            $form->integer('version', 0, 2147483646),
            $form->search('name', 480),
        ));
        return $this->respond($this->queries->execute(new InstitutionProfileQuery()));
    }

    public function notices(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new \Domain\Workspace\Command\SaveSecurityNoticeSettingsCommand(
            $form->integer('version', 0, 2147483646),
            $form->requiredBoolean('notify_new_browser'),
            $form->requiredBoolean('notify_sign_in_access'),
        ));
        return $this->respond($this->queries->execute(new InstitutionProfileQuery()));
    }

    public function moodlePrivacy(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $this->commands->execute(new SaveMoodlePrivacySettingCommand(
            $form->integer('version', 0, 2147483646),
            $form->requiredBoolean('moodle_hide_restricted_contact'),
        ));
        return $this->respond($this->queries->execute(new InstitutionProfileQuery()));
    }

    public function enrollmentVerification(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        if (!$form->has('note')) {
            throw new \InvalidArgumentException('An enrollment verification note field is required.');
        }
        // An empty note clears it; the domain value object applies the single-paragraph and length rules.
        $this->commands->execute(new \Domain\Workspace\Command\SaveEnrollmentVerificationSettingCommand(
            $form->integer('version', 0, 2147483646),
            $form->requiredBoolean('enrollment_verification_enabled'),
            $form->search('note', 2000),
        ));
        return $this->respond($this->queries->execute(new InstitutionProfileQuery()));
    }

    private function respond(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }
}
