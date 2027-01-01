<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\Repository\CampusRepository;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

/**
 * The signed-in person's next steps across their own applications, holds, waitlists, registration windows,
 * accounts (balances, payment plans, payments in progress, refunds and 1098-T requests), financial aid offers and
 * SAP notices, fees, agreements,
 * transcript requests, advising and profile. Every source is an existing owner read;
 * this only gathers and orders them. A source that cannot be verified right now becomes an "unavailable" item
 * instead of hiding the others.
 * Reads only: nothing is recorded.
 */
final readonly class NextStepsService
{
    public function __construct(
        private CampusRepository $repository,
        private StudentAccess $access,
        private Clock $clock,
        private ApplicationNextSteps $applications,
        private HoldNextSteps $holds,
        private WaitlistNextSteps $waitlists,
        private RegistrationNextSteps $registration,
        private BalanceNextSteps $balances,
        private AgreementNextSteps $agreements,
        private FeeNextSteps $fees,
        private AdvisingNextSteps $advising,
        private TranscriptNextSteps $transcripts,
        private ProfileNextSteps $profile,
        private PaymentPlanNextSteps $plans,
        private PaymentNextSteps $payments,
        private RefundNextSteps $refunds,
        private TaxFormNextSteps $taxForms,
        private AidNextSteps $aid,
    ) {
    }

    /** @return array{person_id:string,timezone:string,items:list<array<string,mixed>>,more:int,students:bool} */
    public function forOwner(?EntityId $expectedPerson = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->repository->personForUser($actor);
        $this->verify($actor, $person, $expectedPerson);
        $students = array_map(
            static fn(array $row): EntityId => new EntityId($row['id']),
            $this->repository->studentLinks($person),
        );
        $context = new NextStepContext($actor, $person, $students, $this->clock->now());
        $arranged = self::gather([
            'applications' => fn(): array => $this->applications->collect($context),
            'holds' => fn(): array => $this->holds->collect($context),
            'waitlists' => fn(): array => $this->waitlists->collect($context),
            'registration' => fn(): array => $this->registration->collect($context),
            'accounts' => fn(): array => $this->balances->collect($context),
            'accounts:plans' => fn(): array => $this->plans->collect($context),
            'accounts:payments' => fn(): array => $this->payments->collect($context),
            'accounts:refunds' => fn(): array => $this->refunds->collect($context),
            'accounts:tax_forms' => fn(): array => $this->taxForms->collect($context),
            'aid' => fn(): array => $this->aid->collect($context),
            'fees' => fn(): array => $this->fees->collect($context),
            'agreements' => fn(): array => $this->agreements->collect($context),
            'transcripts' => fn(): array => $this->transcripts->collect($context),
            'advising' => fn(): array => $this->advising->collect($context),
            'profile' => fn(): array => $this->profile->collect($context),
        ]);
        $this->verify($actor, $person, $expectedPerson);
        return [
            'person_id' => $person->value,
            'timezone' => $context->now->getTimezone()->getName(),
            'students' => $students !== [],
            ...$arranged,
        ];
    }

    /**
     * Run each source on its own. A key names the source's area, optionally followed by ":" and a source name
     * when one area has several sources. A temporarily unverifiable source yields one "unavailable" item for its
     * area (once per area, however many of its sources failed); an ownership refusal is never softened and stops
     * the whole read.
     *
     * @param array<string, callable(): list<array<string, mixed>>> $sources
     * @return array{items: list<array<string, mixed>>, more: int}
     */
    public static function gather(array $sources): array
    {
        $items = [];
        $unchecked = [];
        foreach ($sources as $key => $source) {
            $area = explode(':', $key, 2)[0];
            try {
                array_push($items, ...$source());
            } catch (AccessDeniedException $denied) {
                throw $denied;
            } catch (
                CorruptHistoryException | HistoryReadLimitException | RecordNotFoundException
                | ConcurrentModificationException | \DomainException | \RuntimeException
            ) {
                if (!isset($unchecked[$area])) {
                    $unchecked[$area] = true;
                    $items[] = NextSteps::unavailable($area);
                }
            }
        }
        return NextSteps::arrange($items);
    }

    private function verify(EntityId $actor, EntityId $person, ?EntityId $expectedPerson): void
    {
        if (
            ($expectedPerson !== null && $expectedPerson->value !== $person->value)
            || $this->access->authenticatedUserId()->value !== $actor->value
            || $this->repository->personForUser($actor)->value !== $person->value
        ) {
            throw new AccessDeniedException();
        }
    }
}
