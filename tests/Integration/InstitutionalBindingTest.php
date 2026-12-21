<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\{AccessDeniedException, RecordNotFoundException};
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalBindingFixture;

final class InstitutionalBindingTest extends TestCase
{
    private function fixture(): InstitutionalBindingFixture
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
        return new InstitutionalBindingFixture();
    }

    public function testReviewedIdentityCreatesActualProtectedBindingAndOwnershipFactsOnly(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $f->configure();
        $s = $f->service();
        $before = $f->people->sis->sql->rows('sis_history_events');
        $context = $s->context($p->id);
        self::assertSame(0, $context['version']);
        self::assertFalse($context['providers'][0]['linked']);
        $input = $f->input($p);
        $review = $s->review($p->id, 0, $input, 'Fictional verified directory mapping.');
        self::assertSame($before, $f->people->sis->sql->rows('sis_history_events'));
        $accepted = $s->confirm(
            $p->id,
            0,
            $input,
            'Fictional verified directory mapping.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        self::assertSame('linked', $accepted['action']);
        self::assertSame(1, $accepted['version']);
        self::assertCount(count($before) + 2, $f->people->sis->sql->rows('sis_history_events'));
        $current = $s->context($p->id);
        self::assertTrue($current['providers'][0]['linked']);
        self::assertTrue($current['providers'][0]['connection_matches']);
        self::assertFalse($current['providers'][0]['provider_enabled']);
        $after = $f->people->sis->sql->rows('sis_history_events');
        self::assertSame($accepted, $s->confirm(
            $p->id,
            0,
            $input,
            'Fictional verified directory mapping.',
            new EntityId($review['operation_id']),
            $review['review_token']
        ));
        self::assertSame($after, $f->people->sis->sql->rows('sis_history_events'));
        self::assertStringNotContainsString($input['subject'], json_encode($after));
    }

    public function testConfirmedReadsBackAnAcceptedBindingWithoutRecordingAnything(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $f->configure();
        $s = $f->service();
        $input = $f->input($p);
        $reason = 'Fictional verified directory mapping.';
        $review = $s->review($p->id, 0, $input, $reason);
        $operation = new EntityId($review['operation_id']);
        $sql = $f->people->sis->sql;
        try {
            $s->confirmed($p->id, 0, $input, $reason, $operation, $review['review_token']);
            self::fail('An unrecorded binding change was read back.');
        } catch (RecordNotFoundException) {
            self::assertFalse($s->context($p->id)['providers'][0]['linked']);
        }
        $accepted = $s->confirm($p->id, 0, $input, $reason, $operation, $review['review_token']);
        $events = $sql->rows('sis_history_events');
        $audit = $sql->rows('sis_audit');
        self::assertSame($accepted, $s->confirmed($p->id, 0, $input, $reason, $operation, $review['review_token']));
        self::assertSame($events, $sql->rows('sis_history_events'));
        self::assertSame($audit, $sql->rows('sis_audit'));
        $this->expectException(AccessDeniedException::class);
        $s->confirmed($p->id, 0, $input, 'A different fictional reason.', $operation, $review['review_token']);
    }
}
