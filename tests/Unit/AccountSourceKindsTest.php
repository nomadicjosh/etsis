<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codefy\Domain\EventSourcing\EventStream;
use Domain\Aid\Finance\AidAccountSources;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Service\AccountSourceKinds;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\AccountSource;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use DomainException;
use PHPUnit\Framework\TestCase;

final class AccountSourceKindsTest extends TestCase
{
    /** @var list<\Domain\Finance\Service\AccountSourceKind> */
    private array $installed = [];

    protected function setUp(): void
    {
        $this->installed = AccountSourceKinds::replace(AidAccountSources::kinds());
    }

    protected function tearDown(): void
    {
        AccountSourceKinds::replace($this->installed);
    }

    public function testAnExternallyFundedPostingFailsClosedWithoutItsInstalledKind(): void
    {
        [, $source, $operation] = $this->fundedAccount();
        AccountSourceKinds::replace([]);
        $fresh = StudentAccount::open(new AccountId(), EntityId::generate(), EntityId::generate(), 'USD');

        $this->expectException(DomainException::class);
        $fresh->post($operation, EntryType::Payment, new Money(5000, 'USD'), EntityId::generate(), source: $source);
    }

    public function testRecordedSourcesReplayAndStayRestrictedWithoutTheirOriginatingContext(): void
    {
        [$account, $source, $operation] = $this->fundedAccount();
        $events = iterator_to_array($account->getRecordedEvents(), false);
        AccountSourceKinds::replace([]);

        $replayed = StudentAccount::reconstituteFromEventStream(new EventStream($account->aggregateId(), $events));

        self::assertSame(-5000, $replayed->balance()->minor);
        self::assertSame($source->facts, $replayed->source($operation)?->facts);
        self::assertNull($replayed->paymentDetails($operation));
        self::assertSame(0, $replayed->entry($operation)['remaining_refundable_minor']);
        $this->expectException(DomainException::class);
        $replayed->reversalBalance($operation);
    }

    public function testInstalledAidKindKeepsItsReceiptReferenceAndReturnPath(): void
    {
        [$account, $source, $operation] = $this->fundedAccount();

        self::assertSame('AID.' . $source->facts['package_id'], $account->paymentDetails($operation)?->reference);
        self::assertSame($source->facts['package_id'], $account->entry($operation)['aid_package_id']);
        self::assertTrue($account->matchesSource($operation, $source, null));
        self::assertSame(0, $account->reversalBalance($operation, true)->minor);
    }

    public function testASourceKeyCannotBeClaimedByAnotherKind(): void
    {
        $this->expectException(\LogicException::class);
        $other = $this->createStub(\Domain\Finance\Service\AccountSourceKind::class);
        $other->method('key')->willReturn('aid_receipt');
        AccountSourceKinds::register($other);
    }

    /** @return array{StudentAccount, AccountSource, EntityId} */
    private function fundedAccount(): array
    {
        $receipt = new \Domain\Aid\ValueObject\AidReceipt([
            'package_id' => EntityId::generate()->value,
            'event_id' => EntityId::generate()->value,
            'fund_id' => EntityId::generate()->value,
            'minor' => 5000,
            'currency' => 'USD',
            'liability' => [
                'id' => EntityId::generate()->value,
                'code' => '2400',
                'title' => 'Fictional grant liability',
            ],
        ]);
        $account = StudentAccount::open(new AccountId(), EntityId::generate(), EntityId::generate(), 'USD');
        $source = $receipt->accountSource();
        $account->post(
            $receipt->operation(),
            EntryType::Payment,
            new Money(5000, 'USD'),
            EntityId::generate(),
            source: $source,
        );
        return [$account, $source, $receipt->operation()];
    }
}
