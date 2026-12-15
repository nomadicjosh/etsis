<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Domain\Portal\Repository\CampusRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SisFixture;

final class CampusAccountOverviewReadTest extends TestCase
{
    public function testOverviewReturnsOnlyOwnedCurrentAccountFactsWithoutProfileOrLedgerInternals(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';

        $sis = new SisFixture();
        $factory = function (CampusRepository $base): CampusRepository {
            $proxy = $this->createStub(CampusRepository::class);
            foreach ((new ReflectionClass(CampusRepository::class))->getMethods() as $method) {
                if ($method->name !== 'profileContext') {
                    $name = $method->name;
                    $proxy->method($name)->willReturnCallback(static fn(...$args) => $base->$name(...$args));
                }
            }
            $proxy->method('profileContext')->willThrowException(
                new \RuntimeException('Unrelated profile view unavailable.')
            );
            return $proxy;
        };
        $fixture = new CampusFixture($sis, $factory);
        $student = $sis->student();
        $section = $sis->section();
        $sis->service->register($student->id, $section->id);
        $history = EventStoreFixture::historyDigest($sis->sql);
        $data = $fixture->service->accountOverview();
        self::assertSame(['students', 'accounts', 'payment_id'], array_keys($data));
        self::assertSame([['id' => $student->id->value]], $data['students']);
        self::assertCount(1, $data['accounts']);
        self::assertSame(
            ['id', 'student_id', 'term_id', 'currency', 'balance_minor'],
            array_keys($data['accounts'][0])
        );
        self::assertSame(10000, $data['accounts'][0]['balance_minor']);
        self::assertSame('USD', $data['accounts'][0]['currency']);
        self::assertSame($sis->term->value, $data['accounts'][0]['term_id']);
        self::assertSame($history, EventStoreFixture::historyDigest($sis->sql));
    }

    public function testFinanceAuthorityCannotReadAnotherProtectedAccountThroughAMisleadingProjection(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';

        $fixture = new CampusFixture();
        $sis = $fixture->sis;
        $owner = $sis->access->actor;
        $student = $sis->student();
        $sis->access->actor = $sis->user();
        $other = $sis->student();
        $sis->service->register($other->id, $sis->section()->id);
        $account = $sis->sql->rows('sis_student_accounts', ['student_id' => $other->id->value], 1)[0];
        $sis->sql->update('sis_student_accounts', ['student_id' => $student->id->value], ['id' => $account['id']]);
        $sis->access->actor = $owner;
        $sis->access->staff = true;
        $history = EventStoreFixture::historyDigest($sis->sql);
        try {
            $fixture->service->accountOverview();
            self::fail('Staff finance authority substituted for canonical account ownership.');
        } catch (AccessDeniedException | \Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($history, EventStoreFixture::historyDigest($sis->sql));
            self::assertSame(
                $student->id->value,
                $sis->sql->rows('sis_student_accounts', ['id' => $account['id']], 1)[0]['student_id']
            );
        }
    }

    #[DataProvider('drifts')]
    public function testFinalContextOwnerAndActorChecksRefuseAndRollBackCoupledChanges(string $drift): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';

        $sis = new SisFixture();
        $person = null;
        $calls = 0;
        $factory = function (CampusRepository $base) use ($sis, &$person, &$calls, $drift): CampusRepository {
            $proxy = $this->createStub(CampusRepository::class);
            foreach ((new ReflectionClass(CampusRepository::class))->getMethods() as $method) {
                if ($method->name !== 'personForUser') {
                    $name = $method->name;
                    $proxy->method($name)->willReturnCallback(static fn(...$args) => $base->$name(...$args));
                }
            }
            $proxy->method('personForUser')->willReturnCallback(
                static function (EntityId $user) use ($base, $sis, &$person, &$calls, $drift): EntityId {
                    $calls++;
                    if ($drift === 'actor') {
                        $sis->access->actor = $sis->user();
                    } else {
                        $sis->sql->update('sis_persons', ['owner_user_id' => null], ['id' => $person->value]);
                    }
                    return $base->personForUser($user);
                }
            );
            return $proxy;
        };
        $fixture = new CampusFixture($sis, $factory);
        $student = $sis->student();
        $person = $student->personId;
        $sis->service->register($student->id, $sis->section()->id);
        $persons = $sis->sql->rows('sis_persons');
        $accounts = $sis->sql->rows('sis_student_accounts');
        $history = EventStoreFixture::historyDigest($sis->sql);
        try {
            $fixture->service->accountOverview();
            self::fail('The final changed owner context returned account balances.');
        } catch (AccessDeniedException | RecordNotFoundException) {
            self::assertSame(1, $calls);
        }
        self::assertSame($persons, $sis->sql->rows('sis_persons'));
        self::assertSame($accounts, $sis->sql->rows('sis_student_accounts'));
        self::assertSame($history, EventStoreFixture::historyDigest($sis->sql));
    }

    public static function drifts(): array
    {
        return [['owner'], ['actor']];
    }
}
