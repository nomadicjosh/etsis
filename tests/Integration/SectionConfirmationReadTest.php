<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Registration\ValueObject\OfferingCeuChoice;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\OfferingCreditFixture;

/**
 * The reads that follow each section confirmation return the confirm's own receipt, require the reviewing
 * staff member, refuse a review that was never confirmed, and record nothing.
 */
final class SectionConfirmationReadTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/OfferingCreditFixture.php';
    }

    public function testEachConfirmationReadReturnsItsReceiptAndRecordsNothing(): void
    {
        $f = new OfferingCreditFixture();
        $s = $f->sis;
        $section = $f->section->id;

        $version = $s->publishCourse($f->section->courseId);
        $binding = $f->bindings->review($section, $version, 'Fictional binding decision.');
        $this->assertUnconfirmed(fn() => $f->bindings->bound($section, $binding['review_token']));
        $bound = $f->bindings->commit($section, $binding['review_token']);
        $this->assertReadOnly($f, $bound, fn() => $f->bindings->bound($section, $binding['review_token']));

        $term = $s->sql->one('sis_terms', ['id' => $s->term->value]);
        $review = $f->publications->review($section, $term['starts_on'], $term['ends_on'], 'Fictional offering.');
        $this->assertUnconfirmed(fn() => $f->publications->published($section, $review['review_token']));
        $published = $f->publications->publish($section, $review['review_token']);
        $this->assertReadOnly(
            $f,
            $published,
            fn() => $f->publications->published($section, $review['review_token']),
        );

        $selection = $f->publications->reviewSelection(
            $section,
            new EntityId($published['operation_id']),
            'Fictional selection.',
        );
        $this->assertUnconfirmed(fn() => $f->publications->selected($section, $selection['review_token']));
        $selected = $f->publications->select($section, $selection['review_token']);
        $this->assertReadOnly(
            $f,
            $selected,
            fn() => $f->publications->selected($section, $selection['review_token']),
        );

        $f->editor->continuingEducation(
            'sections',
            $section,
            new OfferingCeuChoice('fixed', 9000),
            $f->editor->continuingEducationSettings('sections', $section)['revision'],
        );
        $amendments = $f->amendmentService();
        $amendment = $amendments->review($section, $f->publish(), 'Fictional future offering.');
        $this->assertUnconfirmed(fn() => $amendments->amended($section, $amendment['review_token']));
        $amended = $amendments->commit($section, $amendment['review_token']);
        $this->assertReadOnly(
            $f,
            $amended,
            fn() => $amendments->amended($section, $amendment['review_token']),
        );

        $s->access->actor = $s->user();
        foreach (
            [
                fn() => $f->bindings->bound($section, $binding['review_token']),
                fn() => $f->publications->published($section, $review['review_token']),
                fn() => $f->publications->selected($section, $selection['review_token']),
                fn() => $amendments->amended($section, $amendment['review_token']),
            ] as $read
        ) {
            try {
                $read();
                self::fail('Another staff member read a confirmation.');
            } catch (AccessDeniedException) {
                self::addToAssertionCount(1);
            }
        }
    }

    private function assertUnconfirmed(callable $read): void
    {
        try {
            $read();
            self::fail('An unconfirmed review produced a receipt.');
        } catch (RecordNotFoundException) {
            self::addToAssertionCount(1);
        }
    }

    /** @param array<string,mixed> $receipt */
    private function assertReadOnly(OfferingCreditFixture $f, array $receipt, callable $read): void
    {
        $events = $f->sis->sql->rows('sis_history_events');
        $audit = $f->sis->sql->rows('sis_audit');
        $operations = $f->sis->sql->rows('sis_history_operations');
        self::assertSame($receipt, $read());
        self::assertSame($events, $f->sis->sql->rows('sis_history_events'));
        self::assertSame($audit, $f->sis->sql->rows('sis_audit'));
        self::assertSame($operations, $f->sis->sql->rows('sis_history_operations'));
    }
}
