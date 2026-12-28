<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\ServiceFee\Service\FeeClearance;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Repository\TranscriptRepository;
use Domain\Transcript\Repository\TranscriptUpdatesRepository;
use Domain\Transcript\ValueObject\MailingAddress;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans_html;

/** Private operational status and minimized verified delivery dates. */
final readonly class TranscriptUpdatesService
{
    public function __construct(
        private TranscriptUpdatesRepository $updates,
        private TranscriptRepository $records,
        private PersonAccountRepository $accounts,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private AdmissionsRepository $students,
        private TranscriptArtifactReader $artifacts,
        private FeeClearance $fees,
        private TranscriptOwnerHolds $holds,
        private MessageCipher $cipher,
    ) {
    }

    private function person(EntityId $actor): Person
    {
        $person = $this->accounts->findByUser($actor);
        if (
            $person?->ownerUserId?->value !== $actor->value ||
            $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $person;
    }

    public function page(bool $unreadOnly = true, ?string $afterAt = null, ?EntityId $after = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        if (($afterAt === null) !== ($after === null)) {
            throw new InvalidArgumentException(trans_html("Use the complete transcript notification cursor."));
        }
        if ($afterAt !== null) {
            $at = DateTimeImmutable::createFromFormat("!Y-m-d\TH:i:s.u\Z", $afterAt);
            if (!$at || $at->format("Y-m-d\TH:i:s.u\Z") !== $afterAt) {
                throw new InvalidArgumentException(trans_html("Use a valid transcript notification cursor."));
            }
        }
        $inventory = $this->updates->page($actor, $person->id, $unreadOnly, $afterAt, $after);
        foreach ($inventory as $entry) {
            $notice = new EntityId($entry['id']);
            $row = $this->updates->owned($actor, $person->id, $notice);
            if (
                $row === null
                || $row['id'] !== $notice->value
                || (int) $row['revision'] !== (int) $entry['revision']
                || $row['status'] !== $entry['status']
                || $row['recorded_at'] !== $entry['recorded_at']
                || $row['read_at'] !== $entry['read_at']
                || ($unreadOnly && $row['read_at'] !== null)
            ) {
                throw new ConcurrentModificationException(
                    trans_html("Transcript notifications changed. Reopen the list."),
                );
            }
            $record = $this->noticeContext($actor, $person, $row)['record'];
            if ($record['delivery'] !== $entry['delivery'] || $record['requested_at'] !== $entry['requested_at']) {
                throw new ConcurrentModificationException(
                    trans_html("Transcript notifications changed. Reopen the list."),
                );
            }
        }
        $rows = array_slice($inventory, 0, 20);
        $items = array_map(
            static fn(array $row): array => array_intersect_key(
                $row,
                array_flip(["id", "status", "recorded_at", "requested_at", "delivery"]),
            ) + ["revision" => (int) $row["revision"], "unread" => $row["read_at"] === null],
            $rows,
        );
        if (
            $this->person($actor)->id->value !== $person->id->value ||
            $inventory !== $this->updates->page($actor, $person->id, $unreadOnly, $afterAt, $after)
        ) {
            throw new ConcurrentModificationException(
                trans_html("Transcript notifications changed. Reopen the list."),
            );
        }
        $last = $rows === [] ? null : $rows[array_key_last($rows)];
        return [
            "items" => $items,
            "next" => count($inventory) > 20 ? ["at" => $last["recorded_at"], "id" => $last["id"]] : null,
        ];
    }

    /** Uses fulfillment's existing student/person/request lock order, then the disposable notice. */
    private function lock(EntityId $actor, Person $person, EntityId $notice, array $row): array
    {
        $this->records->lockStudent(new EntityId($row["student_id"]));
        $this->records->lockPerson($person->id);
        $this->records->lockRequest(new EntityId($row["request_id"]));
        $this->updates->lock($notice);
        if (
            $this->person($actor)->id->value !== $person->id->value ||
            $this->updates->owned($actor, $person->id, $notice) !== $row
        ) {
            throw new ConcurrentModificationException(
                trans_html("Transcript notifications changed. Reopen the list."),
            );
        }
        return $this->noticeContext($actor, $person, $row);
    }

    private function noticeContext(EntityId $actor, Person $person, array $row): array
    {
        $request = new EntityId($row["request_id"]);
        $record = $this->records->request($request);
        $latest = $this->records->latest($request);
        $this->requireRequestOwner($actor, $person, $record);
        if (
            $row['person_id'] !== $person->id->value ||
            $row['owner_user_id'] !== $actor->value ||
            $record["id"] !== $request->value ||
            $record["student_id"] !== $row["student_id"] ||
            !in_array($row["status"], ["ready", "fulfilled"], true) ||
            $record["status"] !== $row["status"] ||
            (int) $record["version"] !== (int) $row["revision"] ||
            ($latest["id"] ?? null) !== $row["document_id"] ||
            (int) $latest["prepared_version"] !== (int) $record["version"] - (int) ($row["status"] === "fulfilled")
        ) {
            throw new ConcurrentModificationException(
                trans_html("The transcript request changed. Reopen the notification."),
            );
        }
        return ["record" => $record, "latest" => $latest];
    }

    private function verify(
        EntityId $actor,
        Person $person,
        EntityId $notice,
        ?array $row,
        #[\SensitiveParameter] array $context,
    ): void {
        $request = new EntityId($context["record"]["id"]);
        if (
            $this->person($actor)->id->value !== $person->id->value ||
            $this->updates->owned($actor, $person->id, $notice) != $row ||
            $this->records->request($request) !== $context["record"] ||
            $this->records->latest($request) !== $context["latest"]
        ) {
            throw new ConcurrentModificationException(
                trans_html("The transcript notification changed before completion."),
            );
        }
    }

    public function detail(EntityId $notice): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        return $this->transactions->run(function () use ($actor, $person, $notice): array {
            $row = $this->updates->owned($actor, $person->id, $notice) ?? throw new AccessDeniedException();
            $context = $this->lock($actor, $person, $notice, $row);
            $this->verify($actor, $person, $notice, $row, $context);
            $record = $context["record"];
            return [
                "notice_id" => $notice->value,
                "request_id" => $record["id"],
                "revision" => (int) $row["revision"],
                "requested_at" => $record["requested_at"],
                "delivery" => $record["delivery"],
                "status" => $record["status"],
                "recorded_at" => $row["recorded_at"],
            ];
        });
    }

    private function requireRequestOwner(EntityId $actor, Person $person, array $record): void
    {
        if (
            $record["owner_user_id"] !== $actor->value ||
            $this->students->student(new EntityId($record["student_id"]))->personId->value !== $person->id->value
        ) {
            throw new AccessDeniedException();
        }
    }

    /** Returns independently verified preparation and delivery times without returning transcript contents. */
    public function ownerRequestStatus(EntityId $request): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        try {
            return $this->transactions->run(function () use ($actor, $person, $request): array {
                $initial = $this->records->request($request);
                $this->requireRequestOwner($actor, $person, $initial);
                $this->records->lockStudent(new EntityId($initial["student_id"]));
                $this->records->lockPerson($person->id);
                $this->records->lockRequest($request);
                $record = $this->records->request($request);
                if (
                    $this->person($actor)->id->value !== $person->id->value ||
                    $record["student_id"] !== $initial["student_id"]
                ) {
                    throw new AccessDeniedException();
                }
                $this->requireRequestOwner($actor, $person, $record);
                $preparedAt = null;
                $deliveredAt = null;
                if (in_array($record['status'], ['ready', 'fulfilled'], true)) {
                    $fulfilled = $record['status'] === 'fulfilled';
                    $revision = (int) $record['version'] - ($fulfilled ? 1 : 0);
                    $latest = $this->records->latest($request);
                    if (
                        $latest !== null && $latest['request_id'] === $request->value
                        && $revision > 0 && (int) $latest['prepared_version'] === $revision
                    ) {
                        $preparedAt = $this->verifiedPreparationTime($request, $revision, $latest);
                        if ($fulfilled) {
                            $deliveredAt = $this->verifiedDeliveryTime($request, $revision, $latest);
                        }
                    }
                }
                $fee = $this->ownerFeeReference($record);
                $onHold = in_array($record['status'], ['pending', 'ready'], true)
                    ? $this->holds->forStudent(new EntityId($record['student_id'])) : [];
                $this->requireRequestOwner($actor, $this->person($actor), $record);
                return [
                    "request_id" => $request->value,
                    "version" => (int) $record["version"],
                    "requested_at" => $record["requested_at"],
                    "delivery" => $record["delivery"],
                    "status" => $record["status"],
                ] + ($preparedAt === null ? [] : ['prepared_at' => $preparedAt])
                    + ($deliveredAt === null ? [] : ['delivered_at' => $deliveredAt]) + $fee
                    + ($onHold === [] ? [] : ['on_hold' => $onHold])
                    + ($record['delivery'] === 'mail' ? ['mailed_to' => MailingAddress::fromJson(
                        $this->cipher->open($record['encrypted_recipient']),
                    )->summary()] : []);
            });
        } catch (RecordNotFoundException) {
            throw new AccessDeniedException();
        }
    }

    /** @return array{fee_id?:string,fee_unverified?:true} */
    private function ownerFeeReference(array $record): array
    {
        if (($record['fee_id'] ?? null) === null) {
            return [];
        }
        try {
            $this->fees->verifyTranscript($record);
        } catch (
            CorruptHistoryException | HistoryReadLimitException | RecordNotFoundException | InvalidArgumentException
        ) {
            return ['fee_unverified' => true];
        }
        return ['fee_id' => $record['fee_id']];
    }

    private function verifiedPreparationTime(EntityId $request, int $version, array $latest): ?string
    {
        $document = $this->records->document(new EntityId($latest['id']));
        if (
            $document === null || $document['id'] !== $latest['id'] || $document['request_id'] !== $request->value
            || (int) $document['prepared_version'] !== $version
        ) {
            return null;
        }
        try {
            $prepared = $this->artifacts->prepared($document);
        } catch (\Exception) {
            return null;
        }
        return self::utcTimestamp($prepared['document']['issued_at']);
    }

    private function verifiedDeliveryTime(EntityId $request, int $preparedVersion, array $document): ?string
    {
        $delivery = $this->records->documentDelivery(new EntityId($document['id']));
        if ($delivery === null || $delivery['document_id'] !== $document['id']) {
            return null;
        }
        try {
            $data = $this->artifacts->delivery($delivery);
        } catch (\Exception) {
            return null;
        }
        $value = $data['result']['delivered_at'] ?? null;
        if (
            ($data['request']['request_id'] ?? null) !== $request->value
            || ($data['request']['version'] ?? null) !== $preparedVersion
            || ($data['result']['request_id'] ?? null) !== $request->value
            || ($data['result']['status'] ?? null) !== 'fulfilled'
            || !is_string($value) || ($data['request']['delivered_at'] ?? null) !== $value
        ) {
            return null;
        }
        return self::utcTimestamp($value);
    }

    private static function utcTimestamp(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        try {
            $instant = DateTimeImmutable::createFromFormat(DATE_ATOM, $value);
        } catch (\ValueError) {
            return null;
        }
        return $instant && $instant->getOffset() === 0 && $instant->format(DATE_ATOM) === $value ? $value : null;
    }

    public function read(EntityId $notice, int $revision): void
    {
        $this->mutate($notice, $revision, false);
    }

    /** Deleting an absent notice succeeds, so a retry and a foreign reference look the same. */
    public function delete(EntityId $notice, int $revision): void
    {
        $this->mutate($notice, $revision, true);
    }

    private function mutate(EntityId $notice, int $revision, bool $delete): void
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        $this->transactions->run(function () use ($actor, $person, $notice, $revision, $delete): void {
            $row = $this->updates->owned($actor, $person->id, $notice);
            if ($row === null && $delete) {
                return;
            }
            if ($row === null) {
                throw new AccessDeniedException();
            }
            $context = $this->lock($actor, $person, $notice, $row);
            if ((int) $row["revision"] !== $revision) {
                throw new ConcurrentModificationException(
                    trans_html("Reload the current transcript notification."),
                );
            }
            if ($delete) {
                $this->updates->delete($actor, $person->id, $notice);
                $this->audit->record($actor, "transcript.notification_deleted", $notice);
            } elseif ($row["read_at"] === null) {
                $row["read_at"] = $this->clock
                    ->now()
                    ->setTimezone(new DateTimeZone("UTC"))
                    ->format("Y-m-d\TH:i:s.u\Z");
                $this->updates->markRead($actor, $notice, $row["read_at"]);
                $this->audit->record($actor, "transcript.notification_read", $notice);
            }
            $this->verify($actor, $person, $notice, $delete ? null : $row, $context);
        });
    }
}
