<?php

declare(strict_types=1);

namespace Tests\Integration;

use Closure;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\ValueObject\AwardChange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use HiatusFixture;
use TransferAwardFixture;

final class TransferCompletionTest extends TestCase
{
    private function fixture(bool $legacy): TransferAwardFixture
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $h = new HiatusFixture();
        return new TransferAwardFixture($h->sis, $h->cipher, legacy: $legacy);
    }

    public static function decisions(): array
    {
        $cases = [];
        foreach (['amend', 'void', 'reinstate', 'dates', 'term', 'course', 'replacement'] as $action) {
            foreach ([false, true] as $legacy) {
                foreach (['projection', 'routing', 'superseded'] as $failure) {
                    $cases[$action . ($legacy ? ' observed ' : ' tracked ') . $failure] =
                    [$action, $legacy, $failure];
                }
            }
        }
        return $cases;
    }

    private function snapshot(TransferAwardFixture $t): array
    {
        return [array_map($t->sis->sql->rows(...), [
            'sis_history_events', 'sis_history_streams', 'sis_history_operations',
            'sis_academic_credits', 'sis_transfer_awards', 'sis_transfer_award_changes',
            'sis_transfer_credit_streams', 'sis_credit_course_versions', 'sis_work_pursuit_scopes',
            'sis_student_programs', 'sis_audit',
        ]), $t->sis->financialEvents()];
    }

    private function change(TransferAwardFixture $t, AwardChange $change): array
    {
        $s = $t->service();
        $r = $s->preview($t->student, $t->award, $change);
        return $s->confirm(
            $t->student,
            $t->award,
            new EntityId($r['operation_id']),
            $change,
            $r['revision'],
            $r['review_token'],
        );
    }

    /** Prepare genuine source publications before the command's preservation boundary. */
    private function prepare(TransferAwardFixture $t, string $action, AuditTrail $audit): Closure
    {
        $version = 0;
        if ($action === 'reinstate') {
            $this->change($t, new AwardChange('void', null, null, 'Fictional prior withdrawal of the award.'));
            $version = 1;
        }
        if (in_array($action, ['amend', 'void', 'reinstate'], true)) {
            $change = new AwardChange(
                $action,
                $action === 'void' ? null : 4000,
                $action === 'void' ? null : 'B',
                'Fictional transfer completion review.',
            );
            $r = $t->service()->preview($t->student, $t->award, $change);
            return fn(): array => $t->service($audit)->confirm(
                $t->student,
                $t->award,
                new EntityId($r['operation_id']),
                $change,
                $r['revision'],
                $r['review_token'],
            );
        }
        if (in_array($action, ['dates', 'term'], true)) {
            $term = null;
            if ($action === 'term') {
                $term = EntityId::generate();
                $t->sis->sql->insert('sis_terms', [
                    'id' => $term->value, 'code' => '27/SP', 'starts_on' => '2027-01-04',
                    'ends_on' => '2027-05-20', 'add_drop_ends_on' => '2027-01-15',
                ]);
            }
            $r = $t->periods()->review(
                $t->student,
                $t->award,
                '2026-01-12',
                $version,
                'Fictional verified source chronology.',
                '2026-05-12',
                '2026-08-10',
                $term,
            );
            return fn(): array => $t->periods($audit)->commit($t->student, $t->award, $r['review_token']);
        }
        $course = $action === 'replacement' ? $t->sis->section(20, 0)->courseId : $t->course;
        $publication = $t->sis->publishCourse($course);
        $r = $t->courses()->review(
            $t->student,
            $t->award,
            $publication,
            $version,
            '2026-08-10',
            'Fictional verified receiving course.',
            $course,
        );
        return fn(): array => $t->courses($audit)->commit($t->student, $t->award, $r['review_token']);
    }

    #[DataProvider('decisions')]
    public function testChangedAcceptedStateRollsBackTheWholeNewDecision(
        string $action,
        bool $legacy,
        string $failure,
    ): void {
        $t = $this->fixture($legacy);
        $calls = 0;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($t, $failure, &$calls): void {
            $calls++;
            if ($failure === 'projection') {
                $t->sis->sql->update('sis_academic_credits', [
                    'course_title' => 'Fictional unverified replacement title',
                ], ['id' => $t->credit->value]);
                return;
            }
            if ($failure === 'routing') {
                $t->sis->sql->execute('DELETE FROM sis_transfer_credit_streams WHERE id = ?', [$t->award->value]);
                return;
            }
            $row = $t->sis->sql->one('sis_academic_credits', ['id' => $t->credit->value]);
            $voided = $row['status'] === 'V';
            $this->change($t, new AwardChange(
                $voided ? 'reinstate' : 'void',
                $voided ? 1000 : null,
                $voided ? 'TR' : null,
                'Fictional intervening genuine transfer decision.',
            ));
        });
        $commit = $this->prepare($t, $action, $audit);
        $before = $this->snapshot($t);
        try {
            $commit();
            self::fail('A changed transfer decision was reported as the accepted current result.');
        } catch (CorruptHistoryException | ConcurrentModificationException) {
            self::assertSame(1, $calls);
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public static function changedReceipts(): array
    {
        $cases = [];
        foreach ([false, true] as $legacy) {
            foreach (['kind', 'version', 'created_at', 'encrypted_content'] as $field) {
                $cases[($legacy ? 'observed ' : 'tracked ') . $field] = [$legacy, $field];
            }
        }
        return $cases;
    }

    #[DataProvider('changedReceipts')]
    public function testFinalReceiptChangesCannotReportSuccessfulCompletion(bool $legacy, string $field): void
    {
        $t = $this->fixture($legacy);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($t, $field): void {
            $value = match ($field) {
                'kind' => 'void',
                'version' => 7,
                'created_at' => '2026-08-09T00:00:00+00:00',
                'encrypted_content' => 'Fictional changed receipt',
            };
            $t->sis->sql->update('sis_transfer_award_changes', [$field => $value], ['award_id' => $t->award->value]);
        });
        $commit = $this->prepare($t, 'amend', $audit);
        $before = $this->snapshot($t);
        try {
            $commit();
            self::fail('A changed accepted receipt was returned as a successful correction.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public function testFinalDecisionCheckUsesTheSuppliedHistoryAllowanceWithoutWriting(): void
    {
        $t = $this->fixture(false);
        $receipt = $this->change($t, new AwardChange('amend', 4000, 'B', 'Fictional bounded acceptance.'));
        $before = $this->snapshot($t);
        try {
            $t->sis->transferCredits()->assertCurrentDecision(
                $t->student,
                $t->award,
                new EntityId($receipt['operation_id']),
                $receipt['version'],
                new HistoryReadBudget(maximumEvents: 1),
            );
            self::fail('The final guard ignored its shared replay limit.');
        } catch (HistoryReadLimitException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }
}
