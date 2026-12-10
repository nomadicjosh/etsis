<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\OfferingCreditFixture;

final class SectionPublicationCompletionTest extends TestCase
{
    private function prepare(string $action): array
    {
        require_once dirname(__DIR__) . '/Support/OfferingCreditFixture.php';
        $f = new OfferingCreditFixture();
        $f->bind();
        $s = $f->sis;
        $term = $s->sql->one('sis_terms', ['id' => $s->term->value]);
        if ($action === 'publish') {
            $review = $f->publications->review(
                $f->section->id,
                $term['starts_on'],
                $term['ends_on'],
                'Reviewed current offering.',
            );
        } else {
            $publication = $f->publish();
            if ($action === 'amend') {
                $f->select($publication);
                $s->sql->update('sis_sections', ['fee_minor' => 500], ['id' => $f->section->id->value]);
                $publication = $f->publish();
                $review = $f->amendmentService()->review($f->section->id, $publication, 'Reviewed future offering.');
            } else {
                $review = $f->publications->reviewSelection(
                    $f->section->id,
                    $publication,
                    'Reviewed initial offering.',
                );
            }
        }
        return [$f, $review];
    }

    private function commit(OfferingCreditFixture $f, string $action, array $review, ?AuditTrail $audit = null): array
    {
        return match ($action) {
            'publish' => $f->publicationService($audit)->publish($f->section->id, $review['review_token']),
            'select' => $f->publicationService($audit)->select($f->section->id, $review['review_token']),
            'amend' => $f->amendmentService($audit)->commit($f->section->id, $review['review_token']),
        };
    }

    private function snapshot(OfferingCreditFixture $f): array
    {
        return array_map($f->sis->sql->rows(...), [
            'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_sections', 'sis_terms',
            'sis_section_versions', 'sis_section_version_classes', 'sis_section_offering_versions',
            'sis_enrollments', 'sis_enrollment_section_versions', 'sis_academic_credits', 'sis_academic_credit_streams',
            'sis_registration_streams', 'sis_registration_decisions', 'sis_account_entries', 'sis_account_balances',
            'users', 'sis_persons', 'sis_audit',
        ]);
    }

    public static function changedContexts(): array
    {
        $cases = [];
        foreach (['publish', 'select', 'amend'] as $action) {
            foreach (['fee', 'self-registration', 'term', 'expiry', 'actor', 'permission'] as $mutation) {
                $cases[$action . '-' . $mutation] = [$action, $mutation];
            }
        }
        return $cases;
    }

    public function testNonemptyContactHoursCanBePublishedSelectedAndUsedForRegistration(): void
    {
        [$f, $review] = $this->prepare('publish');
        $f->sis->sectionContactHours()->save($f->section->id, 150, 0);
        $term = $f->sis->sql->one('sis_terms', ['id' => $f->sis->term->value]);
        $r = $f->publications->review(
            $f->section->id,
            $term['starts_on'],
            $term['ends_on'],
            'Reviewed weekly contact.',
        );
        $receipt = $this->commit($f, 'publish', $r);
        $f->select(new EntityId($receipt['operation_id']));
        $student = $f->sis->student();
        $enrollment = $f->sis->service->register($student->id, $f->section->id, true);
        self::assertNotNull($enrollment);
    }

    #[DataProvider('changedContexts')]
    public function testFinalAuditCannotAcceptAChangedSourceActorAuthorityOrExpiredReview(
        string $action,
        string $mutation,
    ): void {
        [$f, $review] = $this->prepare($action);
        $s = $f->sis;
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function (EntityId $actor, string $name, EntityId $subject) use ($f, $s, $mutation): void {
                $s->audit->record($actor, $name, $subject);
                match ($mutation) {
                    'fee' => $s->sql->update('sis_sections', ['fee_minor' => 1234], ['id' => $f->section->id->value]),
                    'self-registration' => $s->sql->update(
                        'sis_sections',
                        ['web_registration' => 0],
                        ['id' => $f->section->id->value],
                    ),
                    'term' => $s->sql->update('sis_terms', ['code' => 'FICTIONAL-CHANGED'], ['id' => $s->term->value]),
                    'expiry' => $s->clock->time = $s->clock->time->modify('+21 minutes'),
                    'actor' => $s->access->actor = $s->user(),
                    'permission' => $s->access->staff = false,
                };
            },
        );
        $before = $this->snapshot($f);
        try {
            $this->commit($f, $action, $review, $audit);
            self::fail('The changed completion context was accepted.');
        } catch (AccessDeniedException | ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public static function actions(): array
    {
        return [['publish'], ['select'], ['amend']];
    }

    #[DataProvider('actions')]
    public function testUnchangedCompletionSucceedsAndExpiredOriginalRetryPreservesAllFacts(string $action): void
    {
        [$f, $review] = $this->prepare($action);
        $receipt = $this->commit($f, $action, $review);
        $before = $this->snapshot($f);
        $f->sis->clock->time = $f->sis->clock->time->modify('+1 day');
        self::assertSame($receipt, $this->commit($f, $action, $review));
        self::assertSame($before, $this->snapshot($f));
    }

    #[DataProvider('actions')]
    public function testAcceptedRetryStillRequiresCurrentAuthority(string $action): void
    {
        [$f, $review] = $this->prepare($action);
        $this->commit($f, $action, $review);
        $before = $this->snapshot($f);
        $f->sis->access->staff = false;
        try {
            $this->commit($f, $action, $review);
            self::fail('An original retry cannot grant revoked authority.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public static function registrationDecisions(): array
    {
        return [['select', false], ['select', true], ['amend', false], ['amend', true]];
    }

    #[DataProvider('actions')]
    public function testProjectionDamageDuringAuditCannotReturnASuccessfulDecision(string $action): void
    {
        [$f, $review] = $this->prepare($action);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function (EntityId $actor, string $name, EntityId $subject) use ($f, $review): void {
                $f->sis->audit->record($actor, $name, $subject);
                $f->sis->sql->update('sis_section_versions', ['capacity' => 999], [
                    'id' => $review['publication_id'] ?? $review['operation_id'],
                ]);
            },
        );
        $before = $this->snapshot($f);
        try {
            $this->commit($f, $action, $review, $audit);
            self::fail('A damaged retained-definition projection was accepted.');
        } catch (ConcurrentModificationException | CorruptHistoryException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    #[DataProvider('actions')]
    public function testALaterDecisionDuringAuditCannotReplaceTheReviewedCompletionHead(string $action): void
    {
        [$f, $review] = $this->prepare($action);
        $term = $f->sis->sql->one('sis_terms', ['id' => $f->sis->term->value]);
        $target = null;
        if ($action !== 'publish') {
            $draft = $f->publications->review(
                $f->section->id,
                $term['starts_on'],
                $term['ends_on'],
                'Another reviewed publication.',
            );
            $target = new EntityId($f->publications->publish($f->section->id, $draft['review_token'])['operation_id']);
        }
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function (EntityId $actor, string $name, EntityId $subject) use ($f, $term, $target): void {
                $f->sis->audit->record($actor, $name, $subject);
                if ($target === null) {
                    $draft = $f->publications->review(
                        $f->section->id,
                        $term['starts_on'],
                        $term['ends_on'],
                        'Later source decision.',
                    );
                    $f->publications->publish($f->section->id, $draft['review_token']);
                } else {
                    $amendments = $f->amendmentService();
                    $draft = $amendments->review($f->section->id, $target, 'Later offering decision.');
                    $amendments->commit($f->section->id, $draft['review_token']);
                }
            },
        );
        $before = $this->snapshot($f);
        try {
            $this->commit($f, $action, $review, $audit);
            self::fail('A later publication or selection was accepted inside completion.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    #[DataProvider('registrationDecisions')]
    public function testRegistrationOrDropDuringFinalAuditCannotSilentlyChangeTheReviewedPopulation(
        string $action,
        bool $drop,
    ): void {
        [$f, $review] = $this->prepare($action);
        $s = $f->sis;
        $student = $s->student();
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function (EntityId $actor, string $name, EntityId $subject) use ($f, $s, $student, $drop): void {
                $s->audit->record($actor, $name, $subject);
                $s->service->register($student->id, $f->section->id, true);
                if ($drop) {
                    $s->service->drop($student->id, $f->section->id);
                }
            },
        );
        $before = $this->snapshot($f);
        try {
            $this->commit($f, $action, $review, $audit);
            self::fail('A changed registration sequence was accepted.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }
}
