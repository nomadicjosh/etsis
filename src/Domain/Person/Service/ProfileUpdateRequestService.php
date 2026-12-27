<?php

declare(strict_types=1);

namespace Domain\Person\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\Repository\ProfileUpdateRequestRepository;
use Domain\Person\ProfileUpdateRequest;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use DateTimeZone;

/** Working follow-up only. Existing profile editors remain the authority for actual data changes. */
final readonly class ProfileUpdateRequestService
{
    public function __construct(
        private ProfileUpdateRequestRepository $requests,
        private PersonProfileAccess $authorization,
        private PersonProfileRepository $people,
        private ProfileLedger $history,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private \Domain\User\Service\AccountSecurityNotices $securityNotices,
    ) {
    }

    /** Current verified labels and their request scope. A follow-up reply is never an identity-change command.
     * @return array{person_id:string,channel:string,given_name:string,family_name:string,institutional_id:string}
     */
    public function identity(?EntityId $id, bool $staff): array
    {
        $actor = $this->authorization->actor();
        $person = $this->authorization->person($actor, $id, $staff);
        return $this->transactions->run(function () use ($actor, $person, $staff): array {
            $this->history->verify($person);
            $this->audit->record($actor, 'person.profile_identity_read', $person->id);
            $current = $this->authorization->person($actor, $person->id, $staff);
            if (
                \Domain\Person\ValueObject\ProfileFacts::of($person)
                !== \Domain\Person\ValueObject\ProfileFacts::of($current)
            ) {
                throw new ConcurrentModificationException('Identity details changed. Reopen the recorded identity.');
            }
            return [
                'person_id' => $person->id->value,
                'channel' => $staff ? 'staff' : 'owner',
                'given_name' => $person->givenName,
                'family_name' => $person->familyName,
                'institutional_id' => $person->institutionalId->value,
            ];
        });
    }

    public function listing(
        ?EntityId $id,
        bool $staff,
        bool $finished = false,
        ?EntityId $after = null,
        ?string $area = null,
    ): array {
        $actor = $this->authorization->actor();
        $person = $this->authorization->person($actor, $id, $staff);
        if ($area !== null && !isset(ProfileUpdateRequest::AREAS[$area])) {
            throw new \Domain\Shared\Exception\ValidationException([
                ['field' => 'area', 'message' => 'Choose an available profile update area.'],
            ]);
        }
        return $this->transactions->run(function () use (
            $actor,
            $person,
            $staff,
            $finished,
            $after,
            $area,
        ): array {
            $this->history->verify($person);
            $rows = $this->requests->page($person->id, $staff ? null : $actor, $finished, $after, $area);
            $items = array_slice($rows, 0, 10);
            $this->audit->record($actor, "person.profile_requests_read", $person->id);
            $current = $this->authorization->person($actor, $person->id, $staff);
            $confirmed = $this->requests->page($person->id, $staff ? null : $actor, $finished, $after, $area);
            $facts = static fn(ProfileUpdateRequest $row): array => $row->facts();
            if (
                $person->ownerUserId?->value !== $current->ownerUserId?->value
                || array_map($facts, $rows) !== array_map($facts, $confirmed)
            ) {
                throw new ConcurrentModificationException(
                    'Profile requests changed. Refresh requests before continuing.'
                );
            }
            return [
                'person_id' => $person->id->value,
                'channel' => $staff ? 'staff' : 'owner',
                'area' => $area,
                'finished' => $finished,
                'after' => $after?->value,
                "items" => array_map(
                    fn(ProfileUpdateRequest $row): array => $this->item($row, $person, $staff),
                    $items,
                ),
                "next_after" => count($rows) > 10 ? end($items)->facts()["id"] : null,
                "new_id" => EntityId::generate()->value,
                "areas" => $area === null ? ProfileUpdateRequest::AREAS : [$area => ProfileUpdateRequest::AREAS[$area]],
            ];
        });
    }

    /**
     * One listed request. Staff also learn whether a proposed sign-in email already belongs to another account, so
     * they can refuse it before changing anything; the owner is never told, as public sign-up never tells either.
     */
    private function item(ProfileUpdateRequest $row, \Domain\Person\Person $person, bool $staff): array
    {
        $facts = $row->facts();
        $view = $row->view($facts["owner_user_id"] !== $person->ownerUserId?->value);
        if ($staff && $facts['requested_email'] !== null) {
            $view['requested_email_in_use'] = $this->authorization->emailHeldByAnother(
                $facts['requested_email'],
                new EntityId($facts['owner_user_id']),
            );
        }
        return $view;
    }

    /** Return only this actor's accepted actions, never messages or internal intent hashes. */
    public function receipts(
        ?EntityId $personId,
        EntityId $id,
        bool $staff,
        ?string $area = null,
        ?string $action = null,
        ?int $version = null,
        #[\SensitiveParameter] ?string $message = null,
    ): array {
        $actor = $this->authorization->actor();
        $person = $this->authorization->person($actor, $personId, $staff);
        $allowed = $staff ? ['request', 'close', 'cancel'] : ['respond', 'ask'];
        if ($action !== null) {
            if (!in_array($action, $allowed, true) || $version === null || $area === null || $message === null) {
                throw new AccessDeniedException();
            }
            $allowed = [$action];
        } elseif ($message !== null || $version !== null) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use (
            $actor,
            $person,
            $id,
            $staff,
            $area,
            $allowed,
            $version,
            $message,
        ): array {
            if ($staff) {
                $this->authorization->lockStaffRoles();
            }
            $this->people->lock($person->id);
            $current = $this->authorization->person($actor, $person->id, $staff);
            $this->history->verify($current);
            $request = $this->requests->find($current->id, $id);
            if ($request === null) {
                return [];
            }
            $facts = $request->facts();
            $sameOwner = $facts['owner_user_id'] === $current->ownerUserId?->value;
            if ((!$staff && !$sameOwner) || ($area !== null && $facts['area'] !== $area)) {
                return [];
            }
            $items = [];
            foreach ($allowed as $name) {
                $receipt = $facts['receipts'][$name] ?? null;
                if (
                    $receipt === null || $receipt['actor_id'] !== $actor->value ||
                    (!$sameOwner && $name !== 'cancel')
                ) {
                    continue;
                }
                if (
                    $message !== null &&
                    !hash_equals($receipt['intent'], $request->intent($name, $version, $message))
                ) {
                    continue;
                }
                $items[] = self::confirmation($receipt['result'], $person->id, $staff, $facts['area'], $name) + [
                    'at' => match ($name) {
                        'request', 'ask' => $facts['created_at'],
                        'respond' => $facts['responded_at'],
                        default => $facts['resolved_at'],
                    },
                ];
            }
            if ($items !== []) {
                $this->audit->record($actor, 'person.profile_request_receipt', $id);
            }
            $verified = $this->authorization->person($actor, $person->id, $staff);
            if ($verified->ownerUserId?->value !== $current->ownerUserId?->value) {
                throw new AccessDeniedException();
            }
            if ($items !== []) {
                $latest = $this->requests->find($verified->id, $id)?->facts();
                if ($latest !== $facts) {
                    throw new ConcurrentModificationException('This request changed. Check the reference again.');
                }
                if ($message === null) {
                    foreach ($items as &$item) {
                        $item['current'] = ['status' => $latest['status'], 'version' => $latest['version']];
                    }
                    unset($item);
                }
            }
            return $items;
        });
    }

    public function request(
        EntityId $personId,
        EntityId $id,
        string $area,
        #[\SensitiveParameter] string $message,
    ): array {
        $actor = $this->authorization->actor();
        $this->authorization->person($actor, $personId, true);
        return $this->transactions->run(function () use (
            $actor,
            $personId,
            $id,
            $area,
            $message,
        ): array {
            $this->authorization->lockStaffRoles();
            $this->people->lock($personId);
            $person = $this->authorization->person($actor, $personId, true);
            $this->history->verify($person);
            $candidate = ProfileUpdateRequest::create(
                $id,
                $personId,
                $person->ownerUserId ?? throw new AccessDeniedException(),
                $actor,
                $area,
                $message,
                $this->now(),
            );
            $old = $this->requests->find($personId, $id);
            if ($old !== null) {
                if (
                    $old->facts()["owner_user_id"] !== $person->ownerUserId->value ||
                    $old->facts()["area"] !== $area
                ) {
                    throw new ConcurrentModificationException(
                        "This request reference was already used.",
                    );
                }
                $result = $old->retry(
                    "request",
                    $actor,
                    $candidate->intent("request", 0, $message),
                );
            } else {
                if ($this->requests->pending($personId, $area)) {
                    throw new ConcurrentModificationException(
                        "An active request already exists for this area. Review it first.",
                    );
                }
                $this->requests->save($candidate, null);
                $this->audit->record($actor, "person.profile_update_requested", $id);
                $result = $candidate->retry(
                    "request",
                    $actor,
                    $candidate->intent("request", 0, $message),
                );
            }
            $this->authorization->person($actor, $personId, true);
            return self::confirmation($result, $personId, true, $area, 'request');
        });
    }

    /**
     * The owner asks the office to review a fact they cannot correct in their own editors. Like a staff request it is
     * working follow-up only: it changes no profile value, and staff resolve it with an owner-visible note.
     */
    public function ask(
        ?EntityId $personId,
        EntityId $id,
        string $area,
        #[\SensitiveParameter] string $message,
        #[\SensitiveParameter] ?string $requestedEmail = null,
    ): array {
        $actor = $this->authorization->actor();
        $this->authorization->person($actor, $personId, false);
        return $this->transactions->run(function () use (
            $actor,
            $personId,
            $id,
            $area,
            $message,
            $requestedEmail,
        ): array {
            $person = $this->authorization->person($actor, $personId, false);
            $this->people->lock($person->id);
            $person = $this->authorization->person($actor, $person->id, false);
            $this->history->verify($person);
            $owner = $person->ownerUserId ?? throw new AccessDeniedException();
            $candidate = ProfileUpdateRequest::ask(
                $id,
                $person->id,
                $owner,
                $area,
                $message,
                $this->now(),
                $requestedEmail,
            );

            $old = $this->requests->find($person->id, $id);
            if ($old !== null) {
                if (
                    $old->facts()["owner_user_id"] !== $owner->value || $old->facts()["area"] !== $area
                    || $old->facts()["origin"] !== "owner"
                ) {
                    throw new ConcurrentModificationException("This request reference was already used.");
                }
                $result = $old->retry("ask", $actor, $candidate->intent("ask", 0, $message));
            } else {
                $proposed = $candidate->facts()['requested_email'];
                // Only the owner's own address is refused here. Whether another account holds it is for staff to
                // see: telling the owner would let any signed-in account test which addresses have accounts.
                if ($proposed !== null && $this->authorization->emailIsOwn($proposed, $owner)) {
                    throw new \Domain\Shared\Exception\ValidationException([
                        ['field' => 'requested_email', 'message' => 'This is already your sign-in email address.'],
                    ]);
                }
                if ($this->requests->pending($person->id, $area)) {
                    throw new ConcurrentModificationException(
                        "An active request already exists for this area. Review it first.",
                    );
                }
                $this->requests->save($candidate, null);
                $this->audit->record($actor, "person.profile_update_asked", $id);
                if ($proposed !== null) {
                    // A signed-in session does not prove who asked: tell the current address in the same commit.
                    $this->securityNotices->requested($owner, $proposed, $id);
                }
                $result = $candidate->retry("ask", $actor, $candidate->intent("ask", 0, $message));
            }
            if ($result === null) {
                throw new ConcurrentModificationException("This request reference was already used.");
            }
            $this->authorization->person($actor, $person->id, false);
            return self::confirmation($result, $person->id, false, $area, 'ask');
        });
    }

    /**
     * Staff worklist of requests ready for review across people: an owner reply or an owner's own request. It returns
     * routing details only, never request wording, and leaves out people this actor may not manage.
     * @return array{items:list<array<string,mixed>>,before:?string,next_before:?string}
     */
    public function reviewQueue(?EntityId $before = null): array
    {
        $actor = $this->authorization->actor();
        $this->authorization->staff($actor);
        return $this->transactions->run(function () use ($actor, $before): array {
            $rows = $this->requests->awaitingReview(11, $before);
            $page = array_slice($rows, 0, 10);
            $items = [];
            foreach ($page as $request) {
                $facts = $request->facts();
                try {
                    $person = $this->authorization->person($actor, new EntityId($facts['person_id']), true);
                } catch (AccessDeniedException | RecordNotFoundException) {
                    continue;
                }
                $this->history->verify($person);
                $items[] = [
                    'id' => $facts['id'],
                    'area' => $facts['area'],
                    'area_label' => ProfileUpdateRequest::AREAS[$facts['area']],
                    'origin' => $facts['origin'],
                    'ready_at' => $facts['responded_at'],
                    'owner_changed' => $facts['owner_user_id'] !== $person->ownerUserId?->value,
                    'person' => [
                        'id' => $person->id->value,
                        'given_name' => $person->givenName,
                        'family_name' => $person->familyName,
                        'institutional_id' => $person->institutionalId->value,
                    ],
                ];
            }
            $this->audit->record($actor, 'person.profile_review_queue_read', $actor);
            $confirmed = $this->requests->awaitingReview(11, $before);
            $facts = static fn(ProfileUpdateRequest $row): array => $row->facts();
            if (array_map($facts, $rows) !== array_map($facts, $confirmed)) {
                throw new ConcurrentModificationException('Profile requests changed. Refresh the list.');
            }
            $this->authorization->staff($actor);
            return [
                'items' => $items,
                'before' => $before?->value,
                'next_before' => count($rows) > 10 ? end($page)->facts()['id'] : null,
            ];
        });
    }

    public function act(
        ?EntityId $personId,
        EntityId $id,
        bool $staff,
        string $action,
        int $version,
        #[\SensitiveParameter] string $message,
    ): array {
        $actor = $this->authorization->actor();
        $person = $this->authorization->person($actor, $personId, $staff);
        if (
            ($staff && !in_array($action, ["close", "cancel"], true)) ||
            (!$staff && $action !== "respond")
        ) {
            throw new AccessDeniedException("Choose an action available in this profile workflow.");
        }
        return $this->transactions->run(function () use (
            $actor,
            $person,
            $id,
            $staff,
            $action,
            $version,
            $message,
        ): array {
            if ($staff) {
                $this->authorization->lockStaffRoles();
            }
            $this->people->lock($person->id);
            $current = $this->authorization->person($actor, $person->id, $staff);
            $this->history->verify($current);
            $request =
                $this->requests->find($person->id, $id) ??
                throw new RecordNotFoundException("Request not found.");
            if (
                $request->facts()["owner_user_id"] !== $current->ownerUserId?->value &&
                (!$staff || $action !== "cancel")
            ) {
                throw new AccessDeniedException(
                    "This request belongs to an earlier account link. Staff must cancel it.",
                );
            }
            $intent = $request->intent($action, $version, $message);
            if (($result = $request->retry($action, $actor, $intent)) === null) {
                $result = $request->change($action, $actor, $version, $message, $this->now());
                $this->requests->save($request, $version);
                $this->audit->record($actor, "person.profile_request_" . $action, $id);
            }
            $this->authorization->person($actor, $person->id, $staff);
            return self::confirmation($result, $person->id, $staff, $request->facts()['area'], $action);
        });
    }

    /**
     * The confirmation of an action this actor already recorded with these exact details, read after the command.
     * It reads the stored receipt only: a missing receipt or different details are refused, never recorded.
     */
    public function outcome(
        ?EntityId $personId,
        EntityId $id,
        bool $staff,
        string $action,
        int $version,
        #[\SensitiveParameter] string $message,
    ): array {
        $actor = $this->authorization->actor();
        $person = $this->authorization->person($actor, $personId, $staff);
        if (!in_array($action, $staff ? ['request', 'close', 'cancel'] : ['respond', 'ask'], true)) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use (
            $actor,
            $person,
            $id,
            $staff,
            $action,
            $version,
            $message,
        ): array {
            $current = $this->authorization->person($actor, $person->id, $staff);
            $this->history->verify($current);
            $request = $this->requests->find($current->id, $id) ?? throw new RecordNotFoundException(
                'Request not found.',
            );
            $facts = $request->facts();
            if ($facts['owner_user_id'] !== $current->ownerUserId?->value && $action !== 'cancel') {
                throw new AccessDeniedException();
            }
            $result = $request->retry($action, $actor, $request->intent($action, $version, $message))
                ?? throw new RecordNotFoundException('Request not found.');
            $this->audit->record($actor, 'person.profile_request_receipt', $id);
            $this->authorization->person($actor, $person->id, $staff);
            return self::confirmation($result, $person->id, $staff, $facts['area'], $action);
        });
    }

    /** Bind the original action result to the authorized view without changing the stored receipt. */
    private static function confirmation(
        array $result,
        EntityId $person,
        bool $staff,
        string $area,
        string $action,
    ): array {
        return [
            'id' => $result['id'],
            'status' => $result['status'],
            'version' => $result['version'],
            'person_id' => $person->value,
            'channel' => $staff ? 'staff' : 'owner',
            'area' => $area,
            'action' => $action,
        ];
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone("UTC"))->format("Y-m-d\TH:i:s\Z");
    }
}
