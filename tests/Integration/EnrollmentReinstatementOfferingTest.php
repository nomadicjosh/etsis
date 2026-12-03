<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\EnrollmentReinstatementFixture;

final class EnrollmentReinstatementOfferingTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/EnrollmentReinstatementFixture.php';
        require_once dirname(__DIR__) . '/Support/OfferingCreditFixture.php';
    }

    private function change(EnrollmentReinstatementFixture $f, array $values): void
    {
        if (array_key_exists('delivery_mode', $values)) {
            $f->sis->sql->update('sis_section_delivery', ['mode' => $values['delivery_mode']], [
                'section_id' => $f->section->id->value,
            ]);
            unset($values['delivery_mode']);
        }
        $f->sis->sql->update('sis_sections', $values, ['id' => $f->section->id->value]);
    }

    private function finances(EnrollmentReinstatementFixture $f): array
    {
        return array_map($f->sis->sql->rows(...), [
            'sis_student_accounts', 'sis_account_entries', 'sis_account_balances',
        ]);
    }

    private function source(EnrollmentReinstatementFixture $f): array
    {
        $id = new \Domain\Registration\ValueObject\EnrollmentHistoryId($f->enrollment->id->value);
        $root = \Domain\Registration\EnrollmentHistory::root($id);
        $store = \EventStoreFixture::framework($f->sis->connection->queryBuilder());
        foreach ($store->getAggregateHistoryFor($id) as $event) {
            $root->acceptHistorical($event);
        }
        return $root->source();
    }

    private function facts(EnrollmentReinstatementFixture $f): array
    {
        return array_map($f->sis->sql->rows(...), [
            'sis_history_events', 'sis_history_streams', 'sis_history_operations',
            'sis_registration_streams', 'sis_registration_decisions', 'sis_academic_credit_streams',
            'sis_enrollments', 'sis_academic_credits', 'sis_sections', 'sis_section_delivery',
            'sis_student_accounts', 'sis_account_entries', 'sis_account_balances', 'sis_audit',
        ]);
    }

    private function published(): array
    {
        $offering = null;
        $f = new EnrollmentReinstatementFixture(beforeRegistration: static function ($f) use (&$offering): void {
            $offering = new \Tests\Support\OfferingCreditFixture($f->sis, section: $f->section);
            $offering->select($offering->publish());
        });
        return [$f, $offering];
    }

    public function testPublishedOperationalAmendmentsRetainTheOriginalAcademicOffering(): void
    {
        [$f, $offering] = $this->published();
        $s = $f->sis;
        $versions = new \Infrastructure\Persistence\Repository\SqlSectionVersionRepository($s->sql);
        $original = $versions->enrollmentVersion($f->enrollment->id)->value;
        $finance = $this->finances($f);
        $faculty = $s->user();
        $s->student($faculty);
        $this->change($f, ['capacity' => 3, 'fee_minor' => 7500,
            'web_registration' => 0, 'faculty_user_id' => $faculty->value]);
        $current = $offering->publish();
        $offering->amend($current);
        $review = $f->review();
        self::assertTrue($review['can_confirm']);
        self::assertSame(
            ['publication', 'capacity', 'web_registration', 'fee_minor', 'faculty_user_id'],
            array_column($review['offering_changes'], 'field')
        );
        $result = $f->confirm($review);
        self::assertSame($original, $versions->enrollmentVersion($f->enrollment->id)->value);
        self::assertSame($original, $s->enrollmentLedger()->summary($f->enrollment->id)['section_version_id']);
        self::assertSame($current->value, $versions->selected($f->section->id)->publication->value);
        self::assertSame($finance, $this->finances($f));
        self::assertSame($result, $f->confirm($review));
        $choices = $s->academicCredits()->choices($f->student->id, $f->section->id, $f->enrollment->id);
        $grade = array_column($choices['items'], 'id', 'code')['F'];
        $grading = $s->academicCredits()->review(
            $f->student->id,
            $f->section->id,
            $f->enrollment->id,
            new EntityId($grade),
            $result['academic_version'],
            reason: 'Fictional final grade after reinstatement.'
        );
        $s->academicCredits()->commit($f->student->id, $f->section->id, $grading['review_token']);
        $facts = $this->facts($f);
        self::assertSame($result, $f->confirm($review));
        self::assertSame($facts, $this->facts($f));
        self::assertSame($original, $versions->enrollmentVersion($f->enrollment->id)->value);
    }

    public function testPublishedInstructionalDateChangesNeedSeparateRegistrarResolution(): void
    {
        [$f, $offering] = $this->published();
        $s = $f->sis;
        $term = $s->sql->one('sis_terms', ['id' => $s->term->value]);
        $review = $offering->publications->review(
            $f->section->id,
            new \DateTimeImmutable($term['starts_on'])->modify('+1 day')->format('Y-m-d'),
            $term['ends_on'],
            'Fictional changed instructional period.'
        );
        $publication = $offering->publications->publish($f->section->id, $review['review_token']);
        $offering->amend(new EntityId($publication['operation_id']));
        $before = $this->facts($f);
        try {
            $f->review();
            self::fail('A changed instructional period silently replaced the original academic basis.');
        } catch (ValidationException) {
            self::assertSame($before, $this->facts($f));
        }
    }

    public function testPublishedOperationalAmendmentAfterReviewRequiresFreshConfirmation(): void
    {
        [$f, $offering] = $this->published();
        $this->change($f, ['capacity' => 3]);
        $offering->amend($offering->publish());
        $review = $f->review();
        $this->change($f, ['capacity' => 4]);
        $offering->amend($offering->publish());
        $before = $this->facts($f);
        try {
            $f->confirm($review);
            self::fail('A later published offering reused a stale reinstatement proof.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($f));
        }
        self::assertSame('A', $f->confirm($f->review())['status']);
    }

    public function testRetainedComparisonMustMatchTheActualProtectedPublications(): void
    {
        [$f, $offering] = $this->published();
        $this->change($f, ['capacity' => 3]);
        $offering->amend($offering->publish());
        $f->confirm($f->review());
        $id = new \Domain\Registration\ValueObject\EnrollmentHistoryId($f->enrollment->id->value);
        $store = \EventStoreFixture::framework($f->sis->connection->queryBuilder());
        $events = iterator_to_array($store->getAggregateHistoryFor($id));
        $facts = $events[2]->metadata()['reinstatement_evidence']['offering_review'];
        $references = array_map(static fn(array $p): array => [
            'section_id' => $p['section_id'], 'version_id' => $p['version_id'],
        ], array_values($facts['publications']));
        $actual = new \Domain\Registration\Service\RetainedSectionReader(
            \EventStoreFixture::history($f->sis->connection->queryBuilder())
        )->publications($references, new \Domain\Shared\EventSourcing\HistoryReadBudget());
        foreach (['original', 'current'] as $side) {
            $facts['publications'][$side]['definition']['instruction_starts_on'] =
            new \DateTimeImmutable($facts['publications'][$side]['definition']['instruction_starts_on'])
                    ->modify('+1 day')->format('Y-m-d');
        }
        $review = new \Domain\Registration\ValueObject\ReinstatementOfferingReview($facts);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $review->verifyRetained($actual);
    }

    public function testOperationalChangesAreReviewedAndRetainedWithoutReplacingOriginalFactsOrMoney(): void
    {
        $f = new EnrollmentReinstatementFixture(selfRegistered: true);
        $s = $f->sis;
        $original = $this->source($f);
        $finance = $this->finances($f);
        $events = $s->sql->rows('sis_history_events');
        $faculty = $s->user();
        $this->change($f, ['capacity' => 3, 'fee_minor' => 7500,
            'web_registration' => 0, 'faculty_user_id' => $faculty->value]);
        $review = $f->review();
        self::assertTrue($review['can_confirm']);
        self::assertSame(
            ['capacity', 'web_registration', 'fee_minor', 'faculty_user_id'],
            array_column($review['offering_changes'], 'field')
        );
        self::assertStringNotContainsString($faculty->value, json_encode($review['offering_changes']));
        $result = $f->confirm($review);
        self::assertSame('N', $result['status']);
        self::assertSame($finance, $this->finances($f));
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $after = $this->source($f);
        self::assertSame($original, $after);
        $retained = $s->enrollmentLedger()->summary($f->enrollment->id);
        self::assertSame($review['offering_changes'], $retained['items'][2]['offering_changes']);
        $this->change($f, ['capacity' => 5, 'fee_minor' => 9000]);
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($result, $f->confirm($review));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame($finance, $this->finances($f));
    }

    public function testAnotherOperationalChangeInvalidatesThePendingReview(): void
    {
        $f = new EnrollmentReinstatementFixture();
        $this->change($f, ['capacity' => 3]);
        $review = $f->review();
        $this->change($f, ['capacity' => 4]);
        $events = $f->sis->sql->rows('sis_history_events');
        try {
            $f->confirm($review);
            self::fail('A changed current offering accepted the earlier review.');
        } catch (ConcurrentModificationException) {
            self::assertSame($events, $f->sis->sql->rows('sis_history_events'));
        }
        self::assertSame(4, $f->review()['offering_changes'][0]['current']);
    }

    public function testOperationalReviewCannotBypassHoldsOrTheCurrentSeatLimit(): void
    {
        foreach (['hold', 'capacity'] as $case) {
            $f = new EnrollmentReinstatementFixture();
            $s = $f->sis;
            $this->change($f, ['capacity' => 2]);
            if ($case === 'hold') {
                $s->restrictions()->create(new \Domain\Student\Restriction(
                    EntityId::generate(),
                    $f->student->personId,
                    'FICTIONAL.HOLD',
                    99,
                    new \Domain\Shared\ValueObject\DateRange($s->clock->now()->modify('-1 day'), null),
                    true
                ), 'Fictional current registration hold.', $s->office);
            } else {
                for ($i = 0; $i < 2; $i++) {
                    $s->service->register($s->student($s->user())->id, $f->section->id, true);
                }
            }
            $review = $f->review();
            self::assertFalse($review['can_confirm'], $case);
            $before = $this->facts($f);
            try {
                $f->confirm($review);
                self::fail('An operational change bypassed ' . $case);
            } catch (ValidationException) {
                self::assertSame($before, $this->facts($f), $case);
            }
        }
    }

    public function testAcademicIdentityCurrencyAndDeliveryChangesStillRequireSeparateResolution(): void
    {
        $amendments = ['code' => 'FICTIONAL.AMEND', 'currency' => 'EUR', 'delivery_mode' => 'online', 'active' => 0];
        foreach ($amendments as $field => $value) {
            $f = new EnrollmentReinstatementFixture();
            $this->change($f, [$field => $value, 'capacity' => 3]);
            $before = $this->facts($f);
            try {
                $f->review();
                self::fail('An unsupported offering amendment was accepted: ' . $field);
            } catch (ValidationException) {
                self::assertSame($before, $this->facts($f), $field);
            }
        }
    }

    public function testFinalOperationalChangesRollBackAllReinstatementEffects(): void
    {
        foreach (['capacity', 'fee_minor', 'web_registration', 'faculty_user_id'] as $field) {
            $f = new EnrollmentReinstatementFixture();
            $s = $f->sis;
            $faculty = $s->user();
            $this->change($f, ['capacity' => 3]);
            $review = $f->review();
            $before = $this->facts($f);
            $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
            $audit->expects(self::once())->method('record')->willReturnCallback(
                function (EntityId $actor, string $action, EntityId $subject) use ($f, $field, $faculty): void {
                    $f->sis->audit->record($actor, $action, $subject);
                    $this->change($f, [$field => match ($field) {
                        'capacity' => 4, 'fee_minor' => 12000, 'web_registration' => 0,
                        'faculty_user_id' => $faculty->value,
                    }]);
                }
            );
            try {
                $f->confirm($review, $audit);
                self::fail('A late offering change escaped final verification: ' . $field);
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $this->facts($f), $field);
            }
        }
    }

    public function testReplayAuthenticatesOriginalOfferingAndCurrentSeatCapacity(): void
    {
        foreach (['original', 'current'] as $side) {
            $f = new EnrollmentReinstatementFixture();
            $this->change($f, ['capacity' => 3]);
            $f->confirm($f->review());
            $store = \EventStoreFixture::framework($f->sis->connection->queryBuilder());
            $id = new \Domain\Registration\ValueObject\EnrollmentHistoryId($f->enrollment->id->value);
            $root = \Domain\Registration\EnrollmentHistory::root($id);
            foreach ($store->getAggregateHistoryFor($id) as $event) {
                if ($event instanceof \Domain\Registration\Event\EnrollmentWasReinstated) {
                    $metadata = $event->metadata();
                    $metadata['reinstatement_evidence']['offering_review'][$side]['capacity'] = 2;
                    $event = \Domain\Registration\Event\EnrollmentWasReinstated::occur(
                        $id,
                        $event->payload(),
                        $metadata
                    )->withPlayhead($event->playhead());
                    try {
                        $root->acceptHistorical($event);
                        self::fail('Altered offering review passed aggregate replay: ' . $side);
                    } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                        self::assertSame('W', $root->facts()['status']);
                    }
                } else {
                    $root->acceptHistorical($event);
                }
            }
        }
    }
}
