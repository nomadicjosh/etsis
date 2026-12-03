<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Shared\EventSourcing\{CorruptHistoryException, HistoryReadBudget, HistoryReadLimitException};
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException, ValidationException};
use Domain\Shared\ValueObject\EntityId;
use Domain\User\ValueObject\InstitutionalSubject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalBindingFixture;

final class InstitutionalBindingSafetyTest extends TestCase
{
    public static function changes(): iterable
    {
        foreach (['expiry', 'subject', 'reason', 'operation', 'actor', 'source', 'accepted-instruction'] as $change) {
            yield $change => [$change];
        }
    }

    #[DataProvider('changes')]
    public function testAReviewCannotAuthorizeAChangedOrExpiredInstruction(string $change): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
        $f = new InstitutionalBindingFixture();
        $p = $f->person();
        $f->configure();
        $input = $f->input($p);
        $reason = 'Fictional independently verified account.';
        $service = $f->service();
        $review = $service->review($p->id, 0, $input, $reason);
        $operation = new EntityId($review['operation_id']);
        $confirm = fn() => $service->confirm($p->id, 0, $input, $reason, $operation, $review['review_token']);
        switch ($change) {
            case 'expiry':
                $f->people->sis->clock->time = $f->people->sis->clock->time->modify('+20 minutes');
                break;
            case 'subject':
                $input['subject'] = 'fictional-different-subject';
                break;
            case 'reason':
                $reason = 'Fictional different instruction.';
                break;
            case 'operation':
                $operation = EntityId::generate();
                break;
            case 'actor':
                $other = $f->person();
                $f->people->access->assign(
                    GrantKind::UserRole,
                    $other->ownerUserId,
                    $f->people->access->roleNamed('super')->id,
                    true
                );
                $f->people->sis->access->actor = $other->ownerUserId;
                break;
            case 'source':
                $f->configure();
                break;
            case 'accepted-instruction':
                $confirm();
                $input['evidence_reference'] = 'FICTIONAL-DIFFERENT-EVIDENCE';
                break;
        }
        $before = $f->people->sis->sql->rows('sis_history_events');
        try {
            $service->confirm($p->id, 0, $input, $reason, $operation, $review['review_token']);
            self::fail('A changed or expired review was accepted.');
        } catch (AccessDeniedException | ConcurrentModificationException | ValidationException) {
            self::assertSame($before, $f->people->sis->sql->rows('sis_history_events'));
        }
    }

    public static function historyFailures(): iterable
    {
        foreach (['institutional_identity_bindings', 'institutional_identity_claim'] as $type) {
            yield $type => [$type];
        }
    }

    #[DataProvider('historyFailures')]
    public function testNeitherAnAlteredBindingNorOwnershipHistoryCanReturnCurrentAuthority(string $type): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
        $f = new InstitutionalBindingFixture();
        $p = $f->person();
        $f->configure();
        $input = $f->input($p);
        $review = $f->service()->review($p->id, 0, $input, 'Fictional mapping.');
        $f->service()->confirm(
            $p->id,
            0,
            $input,
            'Fictional mapping.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $head = $f->people->sis->sql->one('sis_history_streams', ['stream_type' => $type]);
        $row = $f->people->sis->sql->rows('sis_history_events', ['stream_id' => $head['id']], 1)[0];
        $f->people->sis->sql->update(
            'sis_history_events',
            ['sealed_event' => 'fictional-altered'],
            ['id' => $row['id']]
        );
        $this->expectException(CorruptHistoryException::class);
        $f->service()->context($p->id);
    }

    public function testBindingAndOwnershipReadsShareTheCallersBudget(): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
        $f = new InstitutionalBindingFixture();
        $p = $f->person();
        $budget = new HistoryReadBudget(maximumPages: 1);
        $f->ledger->load($p->id, $budget);
        $this->expectException(HistoryReadLimitException::class);
        $f->ledger->claim(new InstitutionalSubject(
            'google',
            'https://accounts.google.com',
            'fictional-subject'
        ), $budget);
    }
}
