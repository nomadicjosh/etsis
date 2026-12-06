<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Domain\Finance\ValueObject\AccountId;
use Domain\Portal\Repository\CampusRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SisFixture;

final class CampusStatementReadOwnershipTest extends TestCase
{
    #[DataProvider('readDrifts')]
    public function testFinalOwnerAndActorChecksRefuseStatementsAndRollBackCoupledChanges(
        string $drift,
    ): void {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';

        $sis = new SisFixture();
        $calls = 0;
        $factory = function (CampusRepository $base) use ($sis, &$calls, $drift): CampusRepository {
            $proxy = $this->createStub(CampusRepository::class);
            foreach ((new ReflectionClass(CampusRepository::class))->getMethods() as $method) {
                if ($method->name !== 'requireOwnedAccount') {
                    $name = $method->name;
                    $proxy->method($name)->willReturnCallback(static fn(...$args) => $base->$name(...$args));
                }
            }
            $proxy->method('requireOwnedAccount')->willReturnCallback(
                static function (EntityId $user, EntityId $account) use ($base, $sis, &$calls, $drift): void {
                    if (++$calls === 2) {
                        if ($drift === 'actor') {
                            $sis->access->actor = $sis->user();
                        } else {
                            $student = $sis->sql->rows('sis_student_accounts', ['id' => $account->value], 1)[0];
                            $person = $sis->admissions->student(new EntityId($student['student_id']))->personId;
                            $sis->sql->update('sis_persons', ['owner_user_id' => null], ['id' => $person->value]);
                        }
                    }
                    $base->requireOwnedAccount($user, $account);
                }
            );
            return $proxy;
        };
        $fixture = new CampusFixture($sis, $factory);
        $student = $sis->student();
        $section = $sis->section();
        $sis->service->register($student->id, $section->id);
        $owner = $sis->access->actor;
        $history = EventStoreFixture::historyDigest($sis->sql);
        $persons = $sis->sql->rows('sis_persons');
        $credits = $sis->sql->rows('sis_academic_credits');
        $accounts = $sis->sql->rows('sis_student_accounts');
        try {
            $account = $fixture->service->me()['accounts'][0]['id'];
            $fixture->service->statement(new AccountId($account));
            self::fail('The changed private owner context returned an account statement.');
        } catch (AccessDeniedException | RecordNotFoundException) {
            self::assertSame(2, $calls);
        }
        self::assertSame($persons, $sis->sql->rows('sis_persons'));
        self::assertSame($credits, $sis->sql->rows('sis_academic_credits'));
        self::assertSame($accounts, $sis->sql->rows('sis_student_accounts'));
        self::assertSame($history, EventStoreFixture::historyDigest($sis->sql));
        $sis->access->actor = $owner;
        self::assertSame($student->id->value, $fixture->repository->ownedStudent($owner, $student->id)['id']);
    }

    public static function readDrifts(): array
    {
        return [
            ['owner'],
            ['actor'],
        ];
    }
}
