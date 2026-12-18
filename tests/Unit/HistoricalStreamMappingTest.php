<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\HistoricalSchemaRegistry;
use Infrastructure\Persistence\EventClassMap;
use PHPUnit\Framework\TestCase;

final class HistoricalStreamMappingTest extends TestCase
{
    /** Every declared stream type must be addressable for verification, receipt and event lookups. */
    public function testEveryRegisteredStreamTypeRoundTripsThroughBothStreamLookups(): void
    {
        $registry = new HistoricalSchemaRegistry();
        $definition = new ReflectionMethod($registry, 'definition');
        $types = [];
        foreach (EventClassMap::registered() as $class) {
            $described = $definition->invoke($registry, $class);
            $types[$described['type']] = [$class, $described['root']];
        }

        $unmapped = [];
        foreach ($types as $type => [$class, $root]) {
            // Singleton streams accept only their published fixed identity.
            $id = defined($root . '::ID') ? constant($root . '::ID') : EntityId::generate()->value;
            try {
                $stream = $registry->stream($type, $id);
                $again = $registry->streamFor($stream->aggregateId);
            } catch (Throwable) {
                $unmapped[] = $type . ' (' . $class . ')';
                continue;
            }
            self::assertSame($type, $stream->type, $class);
            self::assertSame($id, (string) $stream->aggregateId, $class);
            self::assertSame($type, $again->type, $class);
        }

        self::assertSame([], $unmapped, 'Stream types without a stream()/streamFor() mapping.');
    }
}
