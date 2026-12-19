<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Command\ReviewEducationBackgroundCommand;
use Domain\Person\Command\SaveEducationBackgroundCommand;
use Domain\Person\Query\EducationBackgroundQuery;
use Domain\Person\Query\EducationReceiptQuery;
use Domain\Person\Query\EducationSavedVersionQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PersonEducationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function mine(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new EducationBackgroundQuery(FormInput::profileOwner($request))),
        );
    }

    public function mineReceipt(ServerRequest $request): ResponseInterface
    {
        return $this->receipt($request, null);
    }

    public function staffReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->receipt($request, new EntityId($id));
    }

    private function receipt(ServerRequest $request, ?EntityId $person): ResponseInterface
    {
        $form = FormInput::from($request);
        $version = $form->integer('version', 1, 2000);
        $action = $form->optionalText('action', 20);
        $submission = $action === null ? null : [
            'action' => $action,
            'entries' => $action === 'details_updated' ? $this->entries($request) : [],
            'entry_key' => $action === 'details_updated' ? '' : $form->text('entry_key', 40),
            'reason' => $this->reason($request),
        ];
        return new JsonResponse(['receipt' => $this->queries->execute(new EducationReceiptQuery(
            staffPerson: $person,
            version: $version,
            submission: $submission,
            expectedOwner: $person === null ? FormInput::profileOwner($request) : null,
        ))]);
    }

    public function saveMine(ServerRequest $request): ResponseInterface
    {
        $entries = $this->entries($request);
        $version = FormInput::from($request)->integer('version');
        $reason = $this->reason($request);
        $owner = FormInput::profileOwner($request);
        $this->commands->execute(new SaveEducationBackgroundCommand(
            entries: $entries,
            version: $version,
            reason: $reason,
            expectedOwner: $owner,
        ));
        return $this->saved(new EducationSavedVersionQuery(
            entries: $entries,
            version: $version,
            reason: $reason,
            expectedOwner: $owner,
        ));
    }

    public function staff(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new EducationBackgroundQuery(new EntityId($id), true)));
    }

    public function saveStaff(ServerRequest $request, string $id): ResponseInterface
    {
        $person = new EntityId($id);
        $entries = $this->entries($request);
        $version = FormInput::from($request)->integer('version');
        $reason = $this->reason($request);
        $this->commands->execute(new SaveEducationBackgroundCommand(
            entries: $entries,
            version: $version,
            reason: $reason,
            staffPerson: $person,
        ));
        return $this->saved(new EducationSavedVersionQuery(
            entries: $entries,
            version: $version,
            reason: $reason,
            staffPerson: $person,
        ));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) || !is_string($body['entry_key'] ?? null)
            || !is_string($body['review_status'] ?? null)
        ) {
            throw new InvalidArgumentException('Choose an institution and review outcome.');
        }
        $person = new EntityId($id);
        $version = FormInput::from($request)->integer('version');
        $feedback = $this->reason($request);
        $this->commands->execute(new ReviewEducationBackgroundCommand(
            person: $person,
            entryKey: $body['entry_key'],
            status: $body['review_status'],
            version: $version,
            feedback: $feedback,
        ));
        return $this->saved(new EducationSavedVersionQuery(
            entries: [],
            version: $version,
            reason: $feedback,
            staffPerson: $person,
            action: $body['review_status'],
            entryKey: $body['entry_key'],
        ));
    }

    private function saved(EducationSavedVersionQuery $query): ResponseInterface
    {
        return new JsonResponse(['status' => 'saved', 'version' => $this->queries->execute($query)]);
    }

    private function reason(ServerRequest $request): string
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_string($body['reason'] ?? '')) {
            throw new InvalidArgumentException('Supply the reason for this update.');
        }
        return $body['reason'] ?? '';
    }

    /** @return array<mixed> */
    private function entries(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['entries'] ?? null)) {
            throw new InvalidArgumentException('Supply the institutions attended list.');
        }
        return $body['entries'];
    }
}
