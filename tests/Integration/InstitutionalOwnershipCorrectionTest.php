<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Shared\EventSourcing\{CorruptHistoryException, EventPage, HistoricalEventStore, HistoryReadBudget,
HistoryReadLimitException, StoredEvent};
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException, RecordNotFoundException,
ValidationException};
use Domain\Shared\ValueObject\EntityId;
use Domain\User\ValueObject\{InstitutionalIdentity, InstitutionalSubject, InstitutionalSessionContext};
use Domain\User\Event\InstitutionalSubjectOwnershipWasCorrected;
use Domain\User\Service\InstitutionalBindingLedger;
use Domain\User\ValueObject\InstitutionalOwnershipCorrection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalBindingFixture;

final class InstitutionalOwnershipCorrectionTest extends TestCase
{
    public static function providers(): iterable
    {
        yield 'Google' => ['google'];
        yield 'Microsoft' => ['microsoft'];
    }

    private function fixture(): InstitutionalBindingFixture
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
        return new InstitutionalBindingFixture();
    }

    private function bind(InstitutionalBindingFixture $f, Person $person, array $input): void
    {
        $s = $f->service();
        $version = $s->context($person->id)['version'];
        $r = $s->review($person->id, $version, $input, 'Fictional independently verified directory entry.');
        $s->confirm(
            $person->id,
            $version,
            $input,
            'Fictional independently verified directory entry.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    private function input(InstitutionalBindingFixture $f, Person $source, Person $target, string $provider): array
    {
        $link = $f->input($source, $provider);
        return ['provider' => $provider, 'issuer' => $provider === 'google' ? 'https://accounts.google.com'
            : 'https://login.microsoftonline.com/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee/v2.0',
            'subject' => $link['subject'], 'target_person_id' => $target->id->value,
            'evidence_reference' => 'FICTIONAL-OWNERSHIP-REVIEW',
            'verified_identity' => true, 'reviewed_impact' => true];
    }

    private function correct(InstitutionalBindingFixture $f, Person $source, array $input): array
    {
        $s = $f->recovery();
        $r = $s->review($source->id, $input, 'Fictional correction of a wrong-person reservation.');
        return [$s->confirm(
            $source->id,
            $input,
            'Fictional correction of a wrong-person reservation.',
            new EntityId($r['operation_id']),
            $r['review_token']
        ), $r];
    }

    #[DataProvider('providers')]
    public function testCorrectionPreservesFactsRemovesOldLinkAndRequiresAnIndependentNewLink(string $provider): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $setup = $f->configure($provider);
        $this->bind($f, $source, $f->input($source, $provider));
        $setup['enabled'] = true;
        $r = $f->setup->review($provider, 1, $setup, 'Fictional enablement.');
        $f->setup->confirm(
            $provider,
            1,
            $setup,
            'Fictional enablement.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $input = $this->input($f, $source, $target, $provider);
        $identity = new InstitutionalIdentity(
            $provider,
            $input['issuer'],
            $input['subject'],
            $f->input($source, $provider)['provider_email']
        );
        $session = $f->guard()->withAccount($identity, InstitutionalSessionContext::of(...));
        self::assertTrue($f->guard()->permits($session));
        $sql = $f->people->sis->sql;
        $tables = ['users', 'sis_persons', 'sis_access_user_roles', 'sis_access_user_permissions'];
        $before = array_map($sql->rows(...), $tables);
        $events = $sql->rows('sis_history_events');
        [$receipt, $review] = $this->correct($f, $source, $input);
        self::assertTrue($review['will_unlink']);
        self::assertFalse($review['target_has_link']);
        self::assertTrue($receipt['old_link_removed']);
        self::assertSame(2, $receipt['version']);
        self::assertSame($before, array_map($sql->rows(...), $tables));
        $after = $sql->rows('sis_history_events');
        self::assertCount(count($events) + 2, $after);
        foreach ($events as $event) {
            self::assertContains($event, $after);
        }
        self::assertNull($f->ledger->load($source->id, new HistoryReadBudget())->current($provider));
        self::assertNull($f->ledger->load($target->id, new HistoryReadBudget())->current($provider));
        $claim = $f->ledger->claim(
            new InstitutionalSubject($provider, $input['issuer'], $input['subject']),
            new HistoryReadBudget()
        );
        self::assertSame($target->id->value, $claim->claim()->event->payload()['person_id']);
        self::assertFalse($f->guard()->permits($session));
        try {
            $f->guard()->withAccount($identity, static fn() => self::fail('An unlinked identity authenticated.'));
            self::fail('A reservation alone permitted sign-in.');
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $this->bind($f, $target, $f->input($target, $provider));
        $newIdentity = new InstitutionalIdentity(
            $provider,
            $input['issuer'],
            $input['subject'],
            $f->input($target, $provider)['provider_email']
        );
        self::assertSame(
            $target->ownerUserId->value,
            $f->guard()->withAccount($newIdentity, static fn($account) => $account->account->user->value)
        );
        self::assertFalse($f->guard()->permits($session));
        self::assertStringNotContainsString($input['subject'], json_encode($after));
        self::assertStringNotContainsString($input['evidence_reference'], json_encode($sql->rows('sis_audit')));
    }

    #[DataProvider('providers')]
    public function testUnlinkedReservationCanBeCorrectedWithoutChangingOtherProviderLinks(string $provider): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure($provider);
        $this->bind($f, $source, $f->input($source, $provider));
        $this->bind($f, $source, ['provider' => $provider, 'action' => 'unlinked', 'subject' => null,
            'provider_email' => null, 'evidence_reference' => 'FICTIONAL-REMOVAL', 'verified_identity' => true]);
        $other = $f->input($source, $provider);
        $other['subject'] = $provider === 'google' ? 'fictional-other-principal'
        : '12345678-abcd-1234-abcd-123456789abd';
        $this->bind($f, $source, $other);
        $targetLink = $f->input($target, $provider);
        $targetLink['subject'] = $provider === 'google' ? 'fictional-target-principal'
        : '12345678-abcd-1234-abcd-123456789abe';
        $this->bind($f, $target, $targetLink);
        $sourceRoot = $f->ledger->load($source->id, new HistoryReadBudget());
        $targetRoot = $f->ledger->load($target->id, new HistoryReadBudget());
        [$receipt, $r] = $this->correct($f, $source, $this->input($f, $source, $target, $provider));
        self::assertFalse($receipt['old_link_removed']);
        self::assertTrue($r['target_has_link']);
        self::assertSame(
            $sourceRoot->last()->id->value,
            $f->ledger->load($source->id, new HistoryReadBudget())->last()->id->value
        );
        self::assertSame(
            $targetRoot->last()->id->value,
            $f->ledger->load($target->id, new HistoryReadBudget())->last()->id->value
        );
    }

    #[DataProvider('providers')]
    public function testAnAcceptedRetryAfterAReverseCorrectionReturnsOnlyTheOriginalReceipt(string $provider): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure($provider);
        $this->bind($f, $source, $f->input($source, $provider));
        $input = $this->input($f, $source, $target, $provider);
        [$receipt, $review] = $this->correct($f, $source, $input);
        $reverse = $input;
        $reverse['target_person_id'] = $source->id->value;
        $this->correct($f, $target, $reverse);
        $events = $f->people->sis->sql->rows('sis_history_events');
        $f->people->sis->clock->time = $f->people->sis->clock->time->modify('+2 days');
        self::assertSame($receipt, $f->recovery()->confirm(
            $source->id,
            $input,
            'Fictional correction of a wrong-person reservation.',
            new EntityId($review['operation_id']),
            $review['review_token']
        ));
        self::assertSame($events, $f->people->sis->sql->rows('sis_history_events'));
        self::assertNull($f->ledger->load($source->id, new HistoryReadBudget())->current($provider));
    }

    public function testDelegatedLinkManagementCannotRecoverOwnership(): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $admin = $f->people->sis->access->actor;
        $f->people->access->assign(GrantKind::UserRole, $admin, $f->people->access->roleNamed('admin')->id, true);
        $f->people->access->assign(GrantKind::UserRole, $admin, $f->people->access->roleNamed('super')->id, false);
        $this->expectException(AccessDeniedException::class);
        $f->recovery()->context($source->id);
    }

    public static function changes(): iterable
    {
        foreach (
            ['expiry', 'input', 'reason', 'target', 'actor', 'permission', 'source-password', 'target-password',
            'source-profile', 'target-profile', 'settings', 'source-bindings', 'target-bindings'] as $change
        ) {
            yield $change => [$change];
        }
    }

    #[DataProvider('changes')]
    public function testAChangedReviewCannotMoveTheReservationOrRemoveALink(string $change): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure();
        $this->bind($f, $source, $f->input($source));
        $input = $this->input($f, $source, $target, 'google');
        $reason = 'Fictional correction.';
        $r = $f->recovery()->review($source->id, $input, $reason);
        $s = $f->people->sis;
        switch ($change) {
            case 'expiry':
                $s->clock->time = $s->clock->time->modify('+20 minutes');
                break;
            case 'input':
                $input['evidence_reference'] = 'FICTIONAL-CHANGED-INSTRUCTION';
                break;
            case 'reason':
                $reason = 'Fictional changed reason.';
                break;
            case 'target':
                $input['target_person_id'] = $f->person()->id->value;
                break;
            case 'actor':
                $other = $f->person();
                $f->people->access->assign(
                    GrantKind::UserRole,
                    $other->ownerUserId,
                    $f->people->access->roleNamed('super')->id,
                    true
                );
                $s->access->actor = $other->ownerUserId;
                break;
            case 'permission':
                $f->people->access->assign(
                    GrantKind::UserRole,
                    $s->access->actor,
                    $f->people->access->roleNamed('super')->id,
                    false
                );
                break;
            case 'source-password':
            case 'target-password':
                $person = $change === 'source-password' ? $source : $target;
                $f->people->accounts->password(
                    $person->id,
                    'Fictional changed password for review.',
                    $f->people->accounts->view($person->id)['version']
                );
                break;
            case 'source-profile':
            case 'target-profile':
                $person = $change === 'source-profile' ? $source : $target;
                $s->sql->update(
                    'sis_persons',
                    ['given_name' => 'Fictional revised name'],
                    ['id' => $person->id->value]
                );
                break;
            case 'settings':
                $f->configure();
                break;
            case 'source-bindings':
            case 'target-bindings':
                $f->configure('microsoft');
                $person = $change === 'source-bindings' ? $source : $target;
                $this->bind($f, $person, $f->input($person, 'microsoft'));
                break;
        }
        $before = $s->sql->rows('sis_history_events');
        try {
            $f->recovery()->confirm($source->id, $input, $reason, new EntityId($r['operation_id']), $r['review_token']);
            self::fail('A changed review corrected ownership.');
        } catch (AccessDeniedException | ConcurrentModificationException | ValidationException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
        }
    }

    public static function auditMovements(): iterable
    {
        foreach (['sso.ownership_reviewed', 'sso.ownership_corrected', 'sso.ownership_received'] as $phase) {
            foreach (['audit', 'actor', 'permission', 'target-password', 'settings', 'expiry'] as $change) {
                yield $phase . '-' . $change => [$phase, $change];
            }
        }
    }

    #[DataProvider('auditMovements')]
    public function testFinalChecksRollBackBothCorrectionAndPairedRemoval(string $phase, string $change): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure();
        $this->bind($f, $source, $f->input($source));
        $input = $this->input($f, $source, $target, 'google');
        $reason = 'Fictional correction.';
        $r = $f->recovery()->review($source->id, $input, $reason);
        $s = $f->people->sis;
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'users',
            'sis_access_user_roles', 'sis_audit'];
        $before = array_map($s->sql->rows(...), $tables);
        $triggered = false;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (
            EntityId $actor,
            string $action
        ) use (
            $f,
            $s,
            $target,
            $phase,
            $change,
            &$triggered,
        ): void {
            if ($action !== $phase) {
                return;
            }
            $triggered = true;
            match ($change) {
                'audit' => throw new \RuntimeException('Fictional audit failure.'),
                'actor' => $s->access->actor = $s->user(),
                'permission' => $f->people->access->assign(GrantKind::UserRole, $actor,
                    $f->people->access->roleNamed('super')->id, false),
                'target-password' => $f->people->accounts->password(
                    $target->id,
                    'Fictional changed password during audit.', $f->people->accounts->view($target->id)['version']
                ),
                'settings' => $f->configure(),
                'expiry' => $s->clock->time = $s->clock->time->modify('+20 minutes'),
            };
        });
        try {
            $service = $f->recovery($audit);
            if ($phase === 'sso.ownership_reviewed') {
                $service->review($source->id, $input, $reason);
            } else {
                $service->confirm($source->id, $input, $reason, new EntityId($r['operation_id']), $r['review_token']);
            }
            self::fail('A changed final boundary falsely reported completion.');
        } catch (AccessDeniedException | ConcurrentModificationException | ValidationException | \RuntimeException) {
            self::assertTrue($triggered);
            self::assertSame($before, array_map($s->sql->rows(...), $tables));
        }
    }

    #[DataProvider('providers')]
    public function testDisabledAccountsAndRemovedProviderAllowCorrectionWithoutSignIn(string $provider): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure($provider);
        $this->bind($f, $source, $f->input($source, $provider));
        foreach ([$source, $target] as $person) {
            $f->people->accounts->signIn(
                $person->id,
                false,
                $f->people->accounts->view($person->id)['version'],
                EntityId::generate(),
                'Fictional disablement.'
            );
        }
        $remove = ['enabled' => false, 'students_enabled' => false, 'remove_credentials' => true,
            'client_id' => '', 'client_secret' => '', 'authority' => '', 'email_domains' => []];
        $r = $f->setup->review($provider, 1, $remove, 'Fictional provider removal.');
        $f->setup->confirm(
            $provider,
            1,
            $remove,
            'Fictional provider removal.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        [$receipt] = $this->correct($f, $source, $this->input($f, $source, $target, $provider));
        self::assertTrue($receipt['old_link_removed']);
        self::assertFalse($f->people->accounts->view($source->id)['sign_in_enabled']);
        self::assertFalse($f->people->accounts->view($target->id)['sign_in_enabled']);
        self::assertNull($f->ledger->load($target->id, new HistoryReadBudget())->current($provider));
    }

    #[DataProvider('providers')]
    public function testCorrectionClosesActualCookieAndIntegrationReferencesAndNeverRevivesThem(string $provider): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalSessionFixture.php';
        $sessions = new \Tests\Support\InstitutionalSessionFixture($provider);
        $f = $sessions->attempt->bindings;
        $source = $sessions->attempt->person;
        $target = $f->person();
        $cookie = $sessions->login();
        self::assertTrue($sessions->authority->permits($cookie->proof));
        $input = $this->input($f, $source, $target, $provider);
        $this->correct($f, $source, $input);
        self::assertFalse($sessions->authority->permits($cookie->proof));
        self::assertFalse($sessions->authority->activeReference($cookie->proof->sessionId, $source->ownerUserId));
        $input['target_person_id'] = $source->id->value;
        $this->correct($f, $target, $input);
        $this->bind($f, $source, $f->input($source, $provider));
        self::assertFalse($sessions->authority->permits($cookie->proof));
        self::assertFalse($sessions->authority->activeReference($cookie->proof->sessionId, $source->ownerUserId));
        self::assertTrue($sessions->authority->permits($sessions->login()->proof));
    }

    public static function invalidHistory(): iterable
    {
        foreach (
            ['missing-unlink', 'unlink-id', 'source-head', 'target-head', 'previous-claim',
            'source-person', 'source-account', 'target-account', 'intent', 'revision', 'reason'] as $change
        ) {
            yield $change => [$change];
        }
    }

    #[DataProvider('invalidHistory')]
    public function testReplayRejectsAnInventedCorrectionOrPairedRemoval(string $change): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure();
        $this->bind($f, $source, $f->input($source));
        $input = $this->input($f, $source, $target, 'google');
        $this->correct($f, $source, $input);
        $real = \EventStoreFixture::history($f->people->sis->connection->queryBuilder());
        $altered = $this->createStub(HistoricalEventStore::class);
        $altered->method('page')->willReturnCallback(static function (
            $stream,
            $cursor,
            $limit
        ) use (
            $real,
            $change
): EventPage {
            $page = $real->page($stream, $cursor, $limit);
            $events = [];
            foreach ($page->events as $stored) {
                if ($stored->event instanceof InstitutionalSubjectOwnershipWasCorrected) {
                    $data = $stored->event->payload();
                    switch ($change) {
                        case 'missing-unlink':
                            $data['unlink'] = null;
                            break;
                        case 'unlink-id':
                            $data['unlink']['event_id'] = EntityId::generate()->value;
                            break;
                        case 'source-head':
                            $data['source_bindings']['hash'] = str_repeat('a', 64);
                            break;
                        case 'target-head':
                            $data['target_bindings'] = $data['source_bindings'];
                            break;
                        case 'previous-claim':
                            $data['previous_claim']['hash'] = str_repeat('a', 64);
                            break;
                        case 'source-person':
                            $data['previous_person_id'] = EntityId::generate()->value;
                            $data['source_profile']['person_id'] = $data['previous_person_id'];
                            break;
                        case 'source-account':
                            $data['previous_owner_user_id'] = EntityId::generate()->value;
                            break;
                        case 'target-account':
                            $data['owner_user_id'] = EntityId::generate()->value;
                            break;
                        case 'reason':
                            $data['reason'] = 'Fictional rewritten reason.';
                            break;
                    }
                    $data['source_revision'] = InstitutionalOwnershipCorrection::sourceRevision($data);
                    $data['intent'] = $change === 'intent' ? str_repeat('a', 64)
                        : InstitutionalOwnershipCorrection::intent(
                            $stored->context->actor,
                            new EntityId($data['previous_person_id']),
                            InstitutionalOwnershipCorrection::request($data),
                            $data['reason']
                        );
                    $data['review_revision'] = $change === 'revision' ? str_repeat('a', 64)
                        : hash('sha256', $data['intent'] . ':' . $data['source_revision']);
                    $event = InstitutionalSubjectOwnershipWasCorrected::occur(
                        $stored->event->aggregateId(),
                        $data,
                        $stored->event->metadata()
                    )->withPlayhead($stored->event->playhead());
                    $stored = new StoredEvent(
                        $stored->id,
                        $event,
                        $stored->context,
                        $stored->recordedAt,
                        $stored->hash
                    );
                }
                $events[] = $stored;
            }
            return new EventPage($events, $page->nextCursor, $page->throughVersion);
        });
        $this->expectException(CorruptHistoryException::class);
        (new InstitutionalBindingLedger($altered))->claim(new InstitutionalSubject(
            $input['provider'],
            $input['issuer'],
            $input['subject']
        ), new HistoryReadBudget());
    }

    public function testCorrectionVerificationUsesTheSameBoundedHistoryBudget(): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure();
        $this->bind($f, $source, $f->input($source));
        $input = $this->input($f, $source, $target, 'google');
        $this->correct($f, $source, $input);
        $this->expectException(HistoryReadLimitException::class);
        $f->ledger->claim(
            new InstitutionalSubject('google', $input['issuer'], $input['subject']),
            new HistoryReadBudget(maximumPages: 1)
        );
    }

    public static function invalidReviews(): iterable
    {
        foreach (
            ['same-person', 'unclaimed', 'email-subject', 'issuer', 'missing-impact', 'unverified',
            'blank-evidence', 'blank-reason', 'extra-field', 'disabled-operator'] as $change
        ) {
            yield $change => [$change];
        }
    }

    #[DataProvider('invalidReviews')]
    public function testReviewRequiresActualReservationTwoPeopleEvidenceAndCurrentSuper(string $change): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure();
        $this->bind($f, $source, $f->input($source));
        $input = $this->input($f, $source, $target, 'google');
        $reason = 'Fictional independently verified correction.';
        match ($change) {
            'same-person' => $input['target_person_id'] = $source->id->value,
            'unclaimed' => $input['subject'] = 'fictional-unclaimed-subject',
            'email-subject' => $input['subject'] = 'fictional@example.invalid',
            'issuer' => $input['issuer'] = 'https://fictional.example.invalid',
            'missing-impact' => $input['reviewed_impact'] = false,
            'unverified' => $input['verified_identity'] = false,
            'blank-evidence' => $input['evidence_reference'] = '',
            'blank-reason' => $reason = '',
            'extra-field' => $input['automatic_link'] = true,
            'disabled-operator' => $f->people->sis->sql->update(
                'users',
                ['sign_in_enabled' => 0],
                ['user_id' => $f->people->sis->access->actor->value]
            ),
        };
        $before = $f->people->sis->sql->rows('sis_history_events');
        try {
            $f->recovery()->review($source->id, $input, $reason);
            self::fail('An unverified or unauthorized correction review was returned.');
        } catch (ValidationException | AccessDeniedException) {
            self::assertSame($before, $f->people->sis->sql->rows('sis_history_events'));
        }
    }

    public function testConfirmedReadsBackAnAcceptedCorrectionWithoutRecordingAnything(): void
    {
        $f = $this->fixture();
        $source = $f->person();
        $target = $f->person();
        $f->configure('google');
        $this->bind($f, $source, $f->input($source, 'google'));
        $input = $this->input($f, $source, $target, 'google');
        $reason = 'Fictional correction of a wrong-person reservation.';
        $s = $f->recovery();
        $review = $s->review($source->id, $input, $reason);
        $operation = new EntityId($review['operation_id']);
        $sql = $f->people->sis->sql;
        $events = $sql->rows('sis_history_events');
        try {
            $s->confirmed($source->id, $input, $reason, $operation, $review['review_token']);
            self::fail('An unrecorded correction was read back.');
        } catch (RecordNotFoundException) {
            self::assertSame($events, $sql->rows('sis_history_events'));
        }
        $receipt = $s->confirm($source->id, $input, $reason, $operation, $review['review_token']);
        $events = $sql->rows('sis_history_events');
        $audit = $sql->rows('sis_audit');
        self::assertSame($receipt, $s->confirmed($source->id, $input, $reason, $operation, $review['review_token']));
        self::assertSame($events, $sql->rows('sis_history_events'));
        self::assertSame($audit, $sql->rows('sis_audit'));
        $this->expectException(AccessDeniedException::class);
        $s->confirmed($source->id, $input, 'A different fictional reason.', $operation, $review['review_token']);
    }
}
