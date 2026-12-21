<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\StandingProposalFixture;

final class StandingProposalPolicyTest extends TestCase
{
    private function fixture(): StandingProposalFixture
    {
        require_once dirname(__DIR__) . '/Support/StandingProposalFixture.php';
        return new StandingProposalFixture(false);
    }

    public function testAcceptedPolicyRetryKeepsOriginalResultAfterLaterPublicationAndRetirement(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $service = $s->standingPolicies();
        $review = $service->review($f->rules, 0, 'Fictional original policy.');
        $operation = new EntityId($review['publication_id']);
        try {
            $service->published($operation, $review['rules'], 0, $review['reason'], $review['review_token']);
            self::fail('An unpublished policy was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $receipt = $service->publish($operation, $review['rules'], 0, $review['reason'], $review['review_token']);
        $audit = $s->sql->rows('sis_audit');
        self::assertSame(
            $receipt,
            $service->published($operation, $review['rules'], 0, $review['reason'], $review['review_token']),
        );
        self::assertSame($audit, $s->sql->rows('sis_audit'));
        $f->rules['enabled'] = false;
        $f->publish();
        $s->standingService()->saveDefinition(
            new EntityId($f->definitions[1]['id']),
            'GOOD',
            'Fictional retired label',
            false,
            $f->definitions[1]['version'],
            \Domain\Shared\ValueObject\EntityId::generate(),
        );
        $s->clock->time = $s->clock->time->modify('+1 day');
        $before = $f->facts();
        self::assertSame($receipt, $service->publish(
            $operation,
            $review['rules'],
            0,
            $review['reason'],
            $review['review_token']
        ));
        self::assertSame($before, $f->facts());
        $original = $service->publicationReceipt($operation);
        self::assertSame($operation->value, $original['publication_id']);
        self::assertSame($receipt['version'], $original['version']);
        self::assertTrue($original['rules']['enabled']);
        self::assertFalse($original['current']['rules']['enabled']);
        self::assertArrayNotHasKey('actor_id', $original);
        self::assertArrayNotHasKey('reason', $original);
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::once())->method('record')->with(
            $s->access->actor,
            'standing.proposal_policy_receipt_read',
            $operation,
        )->willReturnCallback(static function () use ($s, $operation): void {
            $s->sql->update(
                'sis_history_operations',
                ['sealed_receipt' => 'fictional invalid standing policy receipt'],
                ['id' => $operation->value],
            );
        });
        try {
            $s->standingPolicies($audit)->publicationReceipt($operation);
            self::fail('Lookup returned a publication after its protected evidence changed.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($original, $service->publicationReceipt($operation));
        }
        $s->access->actor = $s->user();
        $this->expectException(\Domain\Shared\Exception\RecordNotFoundException::class);
        $service->publicationReceipt($operation);
    }

    public static function failures(): array
    {
        return [['definition'], ['authority'], ['expiry'], ['audit'], ['counter']];
    }

    #[DataProvider('failures')]
    public function testPublicationFailuresAfterRequiredAuditPreservePolicyHistoryAndRevision(string $failure): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $before = $f->facts();
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($f, $s, $failure): void {
            match ($failure) {
                'definition' => $s->standingService()->saveDefinition(
                    new EntityId($f->definitions[1]['id']),
                    'GOOD',
                    'Fictional changed policy label',
                    false,
                    $f->definitions[1]['version'],
                    \Domain\Shared\ValueObject\EntityId::generate(),
                ),
                'authority' => $s->access->staff = false,
                'expiry' => $s->clock->time = $s->clock->time->modify('+21 minutes'),
                'audit' => throw new \RuntimeException('Fictional policy audit failure.'),
                'counter' => $s->sql->update(
                    'sis_standing_proposal_policy_state',
                    ['version' => 1],
                    ['id' => \Domain\Student\StandingProposalPolicy::ID]
                ),
            };
        });
        try {
            $f->publish($audit);
            self::fail('A failed policy publication committed.');
        } catch (
            \Domain\Shared\Exception\ValidationException | \Domain\Shared\Exception\AccessDeniedException
            | \Domain\Shared\Exception\ConcurrentModificationException | \RuntimeException
        ) {
            self::assertSame($before, $f->facts());
        }
    }
}
