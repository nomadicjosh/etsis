<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Command\ActOnProfileUpdateRequestCommand;
use Domain\Person\Command\AskProfileUpdateCommand;
use Domain\Person\Command\RequestProfileUpdateCommand;
use Domain\Person\Query\ProfileIdentityQuery;
use Domain\Person\Query\ProfileReviewPrivacyQuery;
use Domain\Person\Query\ProfileReviewQueueQuery;
use Domain\Person\Query\ProfileUpdateRequestOutcomeQuery;
use Domain\Person\Query\ProfileUpdateRequestReceiptsQuery;
use Domain\Person\Query\ProfileUpdateRequestsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ProfileUpdateRequestController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function mine(ServerRequest $request): ResponseInterface
    {
        return $this->page($request, FormInput::profileOwner($request), false);
    }

    public function staff(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->page($request, new EntityId($id), true);
    }

    public function mineIdentity(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new ProfileIdentityQuery(FormInput::profileOwner($request), false),
        ));
    }

    public function staffIdentity(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ProfileIdentityQuery(new EntityId($id), true)));
    }

    private function page(ServerRequest $request, ?EntityId $person, bool $staff): ResponseInterface
    {
        $form = new FormInput($request->getQueryParams());
        $after = $form->optionalText('after', 26);
        $area = $form->optionalText('area', 20);
        return new JsonResponse($this->queries->execute(new ProfileUpdateRequestsQuery(
            $person,
            $staff,
            $form->boolean('finished'),
            $after === null || $after === '' ? null : new EntityId($after),
            $area === '' ? null : $area,
        )));
    }

    public function mineReceipts(ServerRequest $request): ResponseInterface
    {
        return $this->receipts($request, null);
    }

    public function staffReceipts(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->receipts($request, new EntityId($id));
    }

    private function receipts(ServerRequest $request, ?EntityId $person): ResponseInterface
    {
        $form = FormInput::from($request);
        $action = $form->optionalText('action', 12);
        $items = $this->queries->execute(new ProfileUpdateRequestReceiptsQuery(
            $person ?? FormInput::profileOwner($request),
            $form->id('request_id'),
            $person !== null,
            $form->optionalText('area', 20),
            $action,
            $action === null ? null : $form->integer('version', 0, 1),
            $action === null ? null : $form->bodyText('message'),
        ));
        return new JsonResponse(['items' => $items]);
    }

    public function create(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = new EntityId($id);
        $requestId = $form->id('request_id');
        $area = $form->text('area', 20);
        $message = $form->bodyText('message');
        $this->commands->execute(new RequestProfileUpdateCommand($person, $requestId, $area, $message));
        return $this->outcome($person, $requestId, true, 'request', 0, $message);
    }

    /** The owner raises their own request about a fact they cannot correct in their editors. */
    public function ask(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = FormInput::profileOwner($request);
        $requestId = $form->id('request_id');
        $area = $form->text('area', 20);
        $message = $form->bodyText('message');
        // Only a sign-in email request names an address; other areas ignore the field rather than store it. A blank
        // or malformed value reaches the domain as empty, so the owner gets the field's own validation message.
        $email = null;
        if ($area === 'email') {
            try {
                $email = $form->optionalText('requested_email', 320) ?? '';
            } catch (\InvalidArgumentException) {
                $email = '';
            }
        }
        $this->commands->execute(new AskProfileUpdateCommand($person, $requestId, $area, $message, $email));
        return $this->outcome($person, $requestId, false, 'ask', 0, $message);
    }

    /** Staff worklist of requests ready for review: routing details only, never request wording. */
    public function reviewQueue(ServerRequest $request): ResponseInterface
    {
        $before = new FormInput($request->getQueryParams())->optionalText('before', 26);
        return new JsonResponse($this->queries->execute(
            new ProfileReviewQueueQuery($before === null || $before === '' ? null : new EntityId($before)),
        ));
    }

    /** One listed person's current student directory notice, read only when staff ask for it. */
    public function reviewPrivacy(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ProfileReviewPrivacyQuery(new EntityId($id))));
    }

    public function respond(ServerRequest $request, string $requestId): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = FormInput::profileOwner($request);
        $id = new EntityId($requestId);
        $version = $form->integer('version');
        $message = $form->bodyText('message');
        $this->commands->execute(
            new ActOnProfileUpdateRequestCommand($person, $id, false, 'respond', $version, $message),
        );
        return $this->outcome($person, $id, false, 'respond', $version, $message);
    }

    public function resolve(ServerRequest $request, string $id, string $requestId): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = new EntityId($id);
        $reference = new EntityId($requestId);
        $action = $form->text('action', 12);
        $version = $form->integer('version');
        $message = $form->bodyText('message');
        $this->commands->execute(
            new ActOnProfileUpdateRequestCommand($person, $reference, true, $action, $version, $message),
        );
        return $this->outcome($person, $reference, true, $action, $version, $message);
    }

    /** After the command, read the confirmation of exactly the action just recorded. */
    private function outcome(
        ?EntityId $person,
        EntityId $id,
        bool $staff,
        string $action,
        int $version,
        #[\SensitiveParameter] string $message,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(
            new ProfileUpdateRequestOutcomeQuery($person, $id, $staff, $action, $version, $message),
        ));
    }
}
