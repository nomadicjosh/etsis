<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellAwardFixture;
use Tests\Support\PellOverpaymentFixture;
use Tests\Support\PellPaidRevisionFixture;
use Tests\Support\PellPostingFixture;
use Tests\Support\PellSettingsFixture;

/** The read-back after each Pell confirmation returns the recorded receipt and records no new fact. */
final class PellConfirmedReadBackTest extends TestCase
{
    private function readsBack(\SisFixture $sis, callable $confirm, callable $confirmed): void
    {
        try {
            $confirmed();
            self::fail('An unrecorded Pell confirmation must not read back.');
        } catch (RecordNotFoundException) {
        }
        $saved = $confirm();
        $events = $sis->sql->rows('sis_history_events');
        self::assertSame($saved, $confirmed());
        self::assertSame($events, $sis->sql->rows('sis_history_events'));
    }

    public function testSettingsReadBack(): void
    {
        require_once dirname(__DIR__) . '/Support/PellSettingsFixture.php';
        $f = new PellSettingsFixture();
        $service = $f->service();
        $input = $f->input();
        $reason = 'Fictional institution configuration.';
        $r = $service->review(2026, 0, $input, $reason);
        $args = [2026, 0, $input, $reason, new EntityId($r['operation_id']), $r['review_token']];
        $this->readsBack($f->sis, fn() => $service->confirm(...$args), fn() => $service->confirmed(...$args));
    }

    public function testAwardReadBack(): void
    {
        require_once dirname(__DIR__) . '/Support/PellAwardFixture.php';
        $f = new PellAwardFixture();
        $student = $f->f->sap->sap->aid->student;
        $input = $f->input();
        $reason = 'Fictional actual award authorization.';
        $r = $f->service->review($student, 2026, 0, $input, $reason);
        $args = [$student, 2026, 0, $input, $reason, new EntityId($r['operation_id']), $r['review_token']];
        $this->readsBack(
            $f->f->sap->sap->aid->g->sis,
            fn() => $f->service->confirm(...$args),
            fn() => $f->service->confirmed(...$args)
        );
    }

    public function testOverpaymentReadBack(): void
    {
        require_once dirname(__DIR__) . '/Support/PellOverpaymentFixture.php';
        $f = new PellOverpaymentFixture();
        $student = $f->g->f->sap->sap->aid->student;
        $input = $f->input();
        $reason = 'Fictional qualified annual assessment.';
        $r = $f->service->review($student, 2026, 0, $input, $reason);
        $args = [$student, 2026, 0, $input, $reason, new EntityId($r['operation_id']), $r['review_token']];
        $this->readsBack(
            $f->g->f->sap->sap->aid->g->sis,
            fn() => $f->service->confirm(...$args),
            fn() => $f->service->confirmed(...$args)
        );
    }

    public function testPostingReadBack(): void
    {
        require_once dirname(__DIR__) . '/Support/PellPostingFixture.php';
        $f = new PellPostingFixture();
        $s = $f->p->f->sap->sap->aid->g->sis;
        $input = $f->input();
        $version = $f->p->ledger->load($f->award)['version'];
        $accountVersion = $s->accounts->get(new AccountId($f->account->value))->playhead();
        $review = $f->review($input);
        $args = [$f->student, 2026, $version, $accountVersion, $input, 'Fictional actual Pell account credit.',
            new EntityId($review['operation_id']), $review['review_token']];
        $this->readsBack($s, fn() => $f->service->confirm(...$args), fn() => $f->service->confirmed(...$args));
    }

    public function testPaidRevisionReadBack(): void
    {
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        $f = new PellPaidRevisionFixture();
        $c = $f->context();
        $input = $f->input($c);
        $review = $f->review($input, $c['version']);
        $args = [$f->posting->student, 2026, $c['version'], $input,
            'Fictional revised paid-award calculation and required follow-up.',
            new EntityId($review['operation_id']), $review['review_token']];
        $this->readsBack(
            $f->posting->p->f->sap->sap->aid->g->sis,
            fn() => $f->service->confirm(...$args),
            fn() => $f->service->confirmed(...$args)
        );
    }
}
