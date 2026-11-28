<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Console\Commands\SendPaymentReceiptsCommand;
use Codefy\Framework\Application;
use Domain\Payments\Service\PaymentReceiptWorker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentReceiptCommandTest extends TestCase
{
    public static function invalid(): iterable
    {
        yield ["0"];
        yield ["6"];
        yield ["1.5"];
    }
    #[DataProvider("invalid")]
    public function testInvalidBatchesCannotResolveADeliveryWorker(
        string $limit,
    ): void {
        $app = new Application(["basePath" => dirname(__DIR__, 2)]);
        $app->delegate(
            PaymentReceiptWorker::class,
            static fn() => throw new \LogicException(
                "Unexpected worker resolution.",
            ),
        );
        self::assertSame(
            2,
            new CommandTester(new SendPaymentReceiptsCommand($app))->execute([
                "--apply" => true,
                "--limit" => $limit,
            ]),
        );
    }
    public function testDefaultInvocationDisplaysUsageWithoutResolvingMail(): void
    {
        $app = new Application(["basePath" => dirname(__DIR__, 2)]);
        $app->delegate(
            PaymentReceiptWorker::class,
            static fn() => throw new \LogicException(
                "Unexpected worker resolution.",
            ),
        );
        $tester = new CommandTester(new SendPaymentReceiptsCommand($app));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString(
            "--apply --limit=1",
            $tester->getDisplay(),
        );
    }
}
