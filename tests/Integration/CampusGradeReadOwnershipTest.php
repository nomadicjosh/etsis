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

final class CampusGradeReadOwnershipTest extends TestCase
{
    #[DataProvider('readDrifts')]
    public function testFinalOwnerAndActorChecksReturnNoScoresAndRollBackCoupledChanges(
        string $operation,
        string $drift,
    ): void {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';

        $sis = new SisFixture();
        $calls = 0;
        $factory = function (CampusRepository $base) use ($sis, &$calls, $drift): CampusRepository {
            $proxy = $this->createStub(CampusRepository::class);
            foreach ((new ReflectionClass(CampusRepository::class))->getMethods() as $method) {
                if ($method->name !== 'ownedStudent') {
                    $name = $method->name;
                    $proxy->method($name)->willReturnCallback(static fn(...$args) => $base->$name(...$args));
                }
            }
            $proxy->method('ownedStudent')->willReturnCallback(
                static function (EntityId $user, EntityId $student) use ($base, $sis, &$calls, $drift): array {
                    if (++$calls === 2) {
                        if ($drift === 'actor') {
                            $sis->access->actor = $sis->user();
                        } else {
                            $person = $sis->admissions->student($student)->personId;
                            $sis->sql->update('sis_persons', ['owner_user_id' => null], ['id' => $person->value]);
                        }
                    }
                    return $base->ownedStudent($user, $student);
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
        try {
            $fixture->service->$operation($student->id, $section->id);
            self::fail('The changed private owner context returned coursework scores.');
        } catch (AccessDeniedException | RecordNotFoundException) {
            self::assertSame(2, $calls);
        }
        self::assertSame($persons, $sis->sql->rows('sis_persons'));
        self::assertSame($credits, $sis->sql->rows('sis_academic_credits'));
        self::assertSame($history, EventStoreFixture::historyDigest($sis->sql));
        $sis->access->actor = $owner;
        self::assertSame($student->id->value, $fixture->repository->ownedStudent($owner, $student->id)['id']);
    }

    public static function readDrifts(): array
    {
        return [
            ['scores', 'owner'],
            ['scores', 'actor'],
            ['gradebookOverview', 'owner'],
            ['gradebookOverview', 'actor'],
        ];
    }
}
