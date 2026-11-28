<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class PaymentPlanMigrationTest extends TestCase
{
    public function testFivePortableDefinitionsAndRepeatedSetupRetainOriginalFactsAndGrants(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
        $s = new \SisFixture();
        $review = $s
            ->paymentPlans()
            ->reviewTemplate(
                null,
                0,
                [
                    "name" => "Fictional retained plan",
                    "currency" => "USD",
                    "sources" => ["term_tuition"],
                    "periods" => [["due_day" => 30, "basis_points" => 10000]],
                ],
                "Fictional migration preservation.",
            );
        $s->paymentPlans()->confirm($review["review_token"]);
        $dialects = ["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"];
        foreach ($dialects as $dialect) {
            $connection = $this->createStub(Connection::class);
            $connection
                ->method("quoteIdentifier")
                ->willReturnCallback(
                    static fn(string $v): string => '"' . $v . '"',
                );
            $compiler = "Qubus\\Expressive\\Schema\\Compiler\\" . $dialect;
            $tables = [
                "sis_payment_plan_templates" => "templates",
                "sis_payment_plan_assignments" => "assignments",
                "sis_account_payment_plans" => "plans",
                "sis_payment_plan_requests" => "requests",
            ];
            foreach ($tables as $name => $method) {
                $table = new CreateTable($name);
                \CreateSisPaymentPlans::$method($table);
                $compiled = json_encode(
                    new $compiler($connection)->create($table),
                    JSON_THROW_ON_ERROR,
                );
                self::assertStringContainsString($name, $compiled);
                self::assertDoesNotMatchRegularExpression(
                    "/DROP |DELETE FROM|AUTO_INCREMENT/i",
                    $compiled,
                );
            }
        }
        $tables = [
            "sis_history_events",
            "sis_payment_plan_templates",
            "sis_payment_plan_assignments",
            "sis_account_payment_plans",
            "sis_payment_plan_requests",
            "sis_access_permissions",
            "sis_access_user_permissions",
            "sis_access_user_roles",
            "sis_access_role_permissions",
        ];
        $before = array_map($s->sql->rows(...), $tables);
        $migration = new \CreateSisPaymentPlans("tuition");
        $migration->setObjectMap(
            new \ArrayObject([
                "phpmig.adapter" => new \Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter(
                    $s->connection,
                    "test_migrations",
                ),
            ]),
        );
        $migration->up();
        $migration->up();
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
    }
}
