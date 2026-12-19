<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\View\ActorNames;
use Domain\Audit\Repository\ActorDirectory;
use Domain\Shared\ValueObject\ActorName;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class ActorNameTest extends TestCase
{
    public function testScreensNameActorsByFirstNameAndLastInitial(): void
    {
        self::assertSame('Joshua P.', ActorName::short('Joshua', 'Parker'));
        self::assertSame('Ana Ó.', ActorName::short(' Ana ', 'ó Briain'));
        self::assertSame('Ren', ActorName::short('Ren', ''));
        self::assertSame('P.', ActorName::short('', 'Parker'));
        self::assertNull(ActorName::short(null, '  '));
    }

    public function testActorReferencesGainNamesInBoundedLookupsWithoutExposingUnknownAccounts(): void
    {
        $directory = new class implements ActorDirectory {
            /** @var list<int> */
            public array $pages = [];

            public function names(array $actors): array
            {
                $this->pages[] = count($actors);
                $names = [];
                foreach ($actors as $actor) {
                    if ($actor->value !== $GLOBALS['unknownActor']) {
                        $names[$actor->value] = 'Fictional ' . substr($actor->value, -1) . '.';
                    }
                }
                return $names;
            }
        };
        $ids = array_map(static fn(): string => EntityId::generate()->value, range(1, 25));
        $GLOBALS['unknownActor'] = $ids[3];
        $items = array_map(static fn(string $id): array => ['actor_id' => $id], [...$ids, $ids[0]]);
        $items[] = ['actor_id' => null];
        $items[] = ['actor_id' => 'not-an-account'];

        $named = new ActorNames($directory)->attach($items);

        self::assertSame([20, 5], $directory->pages);
        self::assertSame('Fictional ' . substr($ids[0], -1) . '.', $named[0]['actor_name']);
        self::assertSame($named[0]['actor_name'], $named[25]['actor_name']);
        self::assertNull($named[3]['actor_name']);
        self::assertNull($named[26]['actor_name']);
        self::assertNull($named[27]['actor_name']);
        unset($GLOBALS['unknownActor']);
    }
}
