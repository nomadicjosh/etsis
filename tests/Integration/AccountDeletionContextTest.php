<?php

declare(strict_types=1);

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Command\DeleteUserCommand;
use Domain\User\Command\DeleteUserCommandHandler;
use Domain\User\Event\UserWasDeleted;
use Domain\User\ValueObject\UserId;
use PHPUnit\Framework\TestCase;
use Qubus\ValueObjects\StringLiteral\StringLiteral;

require_once dirname(__DIR__) . '/Support/PersonManagementFixture.php';

final class AccountDeletionContextTest extends TestCase
{
    public function testDeletionRecordsTrustedActorClockCorrelationAndProtectedReason(): void
    {
        $fixture = new PersonManagementFixture();
        $owner = self::orphanedAccount($fixture);
        $handler = new DeleteUserCommandHandler(
            $fixture->users,
            $fixture->guard,
            $fixture->sis->profileLedger(),
            $fixture->sis->access,
        );

        $handler->handle(new DeleteUserCommand([
            'userId' => new UserId($owner->value),
            'reason' => new StringLiteral('Fictional duplicate account removed after review.'),
        ]));

        $events = $fixture->history->page(new StreamReference(new UserId($owner->value), 'user'), null, 100)->events;
        $deleted = $events[array_key_last($events)];
        self::assertInstanceOf(UserWasDeleted::class, $deleted->event);
        $context = $deleted->context->describe();
        self::assertSame('command', $context['origin']);
        self::assertSame($fixture->sis->access->actor->value, $context['actor_id']);
        self::assertSame(
            $fixture->sis->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
            $context['effective_at']
        );
        self::assertNotNull($context['correlation_id']);
        self::assertSame('Fictional duplicate account removed after review.', $context['reason']);
        self::assertStringNotContainsString('Fictional duplicate', print_r($deleted->context, true));
    }

    public function testForgedActorInRequestInputIsIgnored(): void
    {
        $fixture = new PersonManagementFixture();
        $owner = self::orphanedAccount($fixture);
        $forged = EntityId::generate();
        $handler = new DeleteUserCommandHandler(
            $fixture->users,
            $fixture->guard,
            $fixture->sis->profileLedger(),
            $fixture->sis->access,
        );

        // PropertyCommand ignores keys it does not declare, so a posted actor never reaches the event.
        $before = $fixture->sis->sql->rows('sis_history_events');
        try {
            // The command declares no actor field, so a posted actor is refused outright.
            $handler->handle(new DeleteUserCommand([
                'userId' => new UserId($owner->value),
                'reason' => new StringLiteral('Fictional closure requested by the account holder.'),
                'actor' => $forged,
            ]));
            self::fail('Accepted a request-supplied actor.');
        } catch (\Codefy\CommandBus\Exceptions\CommandPropertyNotFoundException) {
            self::assertSame($before, $fixture->sis->sql->rows('sis_history_events'));
        }
        $handler->handle(new DeleteUserCommand([
            'userId' => new UserId($owner->value),
            'reason' => new StringLiteral('Fictional closure requested by the account holder.'),
        ]));
        $events = $fixture->history->page(new StreamReference(new UserId($owner->value), 'user'), null, 100)->events;
        $context = $events[array_key_last($events)]->context->describe();
        self::assertSame($fixture->sis->access->actor->value, $context['actor_id']);
        self::assertNotSame($forged->value, $context['actor_id']);
    }

    public function testContextFreeAccountSavesAreRefusedAndEarlierEventsStillReplay(): void
    {
        $fixture = new PersonManagementFixture();
        $person = $fixture->person();
        $owner = $person->ownerUserId ?? self::fail('The fictional person needs an account.');
        $before = $fixture->sis->sql->rows('sis_history_events');
        $user = $fixture->users->loadAggregateRoot(new UserId($owner->value));
        $user->deleteUser(new UserId($owner->value));

        try {
            $fixture->users->saveAggregateRoot($user);
            self::fail('Accepted an account event without trusted context.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $fixture->sis->sql->rows('sis_history_events'));
        }

        $replayed = $fixture->users->loadAggregateRoot(new UserId($owner->value));
        self::assertSame($owner->value, (string) $replayed->userId());
    }

    private static function orphanedAccount(PersonManagementFixture $fixture): EntityId
    {
        $person = $fixture->person();
        $owner = $person->ownerUserId ?? self::fail('The fictional person needs an account.');
        // Only a legacy account without a person record may be removed; a person keeps theirs.
        $fixture->sis->connection->pdo->prepare('UPDATE sis_persons SET owner_user_id = NULL WHERE owner_user_id = ?')
            ->execute([$owner->value]);
        return $owner;
    }
}
