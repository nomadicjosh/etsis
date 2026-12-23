<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\StandingProposalFixture;

/**
 * Standing lock order: student, proposal policy, then standing definitions in identity order.
 *
 * Calculating used to take the policy before a definition while reviewing and confirming took definitions
 * first, so two staff members working at the same moment could deadlock. SQLite row locks are no-op
 * updates, so temporary triggers record the order in which each step locks these rows.
 */
final class StandingLockOrderTest extends TestCase
{
    private function fixture(): StandingProposalFixture
    {
        require_once dirname(__DIR__) . '/Support/StandingProposalFixture.php';
        $f = new StandingProposalFixture(true);
        $pdo = $f->sis->connection->pdo;
        $pdo->exec('CREATE TEMP TABLE standing_lock_log (seq INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
        $pdo->exec(
            'CREATE TEMP TRIGGER standing_lock_definition AFTER UPDATE ON main.sis_standing_definitions BEGIN '
            . "INSERT INTO standing_lock_log (name) VALUES ('definition:' || NEW.id); END"
        );
        $pdo->exec(
            'CREATE TEMP TRIGGER standing_lock_policy AFTER UPDATE ON main.sis_standing_proposal_policy_state BEGIN '
            . "INSERT INTO standing_lock_log (name) VALUES ('policy'); END"
        );
        return $f;
    }

    /** @return list<string> */
    private function take(StandingProposalFixture $f): array
    {
        $pdo = $f->sis->connection->pdo;
        $rows = $pdo->query('SELECT name FROM standing_lock_log ORDER BY seq')->fetchAll(\PDO::FETCH_COLUMN);
        $pdo->exec('DELETE FROM standing_lock_log');
        return array_values(array_map('strval', $rows));
    }

    /** @param list<string> $log */
    private function assertPolicyBeforeDefinitions(array $log, string $step): void
    {
        $policy = array_search('policy', $log, true);
        self::assertNotFalse($policy, "$step did not lock the proposal policy.");
        $definitions = array_keys(array_filter($log, static fn(string $n): bool => str_starts_with($n, 'definition:')));
        self::assertNotSame([], $definitions, "$step did not lock a standing definition.");
        self::assertLessThan(min($definitions), $policy, "$step locked a definition before the policy: "
            . implode(', ', $log));
    }

    public function testCalculateReviewAndConfirmLockThePolicyBeforeAnyDefinition(): void
    {
        $f = $this->fixture();
        $f->work();
        $service = $f->sis->standingService();
        $this->take($f);

        $proposal = $service->propose($f->student, $f->pursuit);
        $this->assertPolicyBeforeDefinitions($this->take($f), 'Calculating');

        $view = $service->view($f->student, $f->pursuit);
        $this->take($f);
        $review = $service->review(
            $f->student,
            $f->pursuit,
            [$f->row($proposal)],
            $view['revision'],
            'Fictional lock order review.',
            proposal: $proposal['proposal']
        );
        $this->assertPolicyBeforeDefinitions($this->take($f), 'Reviewing');

        $receipt = $service->commit(
            $f->student,
            $f->pursuit,
            new EntityId($review['operation_id']),
            $review['rows'],
            $review['revision'],
            $review['reason'],
            $review['review_token'],
            proposal: $review['proposal']
        );
        self::assertSame('updated', $receipt['status']);
        $this->assertPolicyBeforeDefinitions($this->take($f), 'Confirming');
    }

    public function testManualDecisionsLockDefinitionsInIdentityOrderWithoutThePolicy(): void
    {
        $f = $this->fixture();
        $service = $f->sis->standingService();
        $ids = array_values(array_map(static fn(array $d): string => $d['id'], $f->definitions));
        self::assertGreaterThanOrEqual(2, count($ids));
        $rows = [];
        $start = 1;
        foreach (array_reverse($f->definitions) as $definition) {
            $rows[] = ['id' => EntityId::generate()->value, 'definition_id' => $definition['id'],
                'code' => $definition['code'], 'title' => $definition['title'],
                'starts_on' => sprintf('2025-%02d-01', $start), 'ends_on' => sprintf('2025-%02d-28', $start),
                'policy_reference' => null];
            $start++;
        }
        $view = $service->view($f->student, $f->pursuit);
        $this->take($f);
        $service->review($f->student, $f->pursuit, $rows, $view['revision'], 'Fictional manual standing order.');
        $log = $this->take($f);
        self::assertNotContains('policy', $log);
        $locked = array_values(array_unique($log));
        $sorted = $locked;
        sort($sorted, SORT_STRING);
        self::assertSame($sorted, $locked, 'Definitions were locked out of identity order: ' . implode(', ', $log));
        self::assertCount(count(array_unique(array_column($rows, 'definition_id'))), $locked);
    }
}
