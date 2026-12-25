<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use DateTimeImmutable;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Portal\Repository\CampusRepository;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Registration\Service\RegistrationWindowService;
use Domain\Shared\Exception\AccessDeniedException;

/**
 * Published self-service registration windows that are open now or open soon, for a person with an active
 * student record. Whether a particular course can be added is still decided by the registration review.
 */
final readonly class RegistrationNextSteps
{
    public const int MAXIMUM_TERMS = 4;
    public const int UPCOMING_DAYS = 60;

    public function __construct(
        private CampusRepository $repository,
        private AdmissionsRepository $admissions,
        private RegistrationWindowService $windows,
        private TermNames $names,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        $active = false;
        foreach ($context->students as $id) {
            $student = $this->admissions->student($id);
            if ($student->personId->value !== $context->person->value) {
                throw new AccessDeniedException();
            }
            $active = $active || $student->active;
        }
        if (!$active) {
            return [];
        }
        $today = $context->now->format('Y-m-d');
        $terms = array_values(array_filter(
            $this->repository->terms(),
            static fn(array $term): bool => (string) $term['ends_on'] >= $today,
        ));
        usort(
            $terms,
            static fn(array $a, array $b): int => [$a['starts_on'], $a['id']] <=> [$b['starts_on'], $b['id']],
        );
        $soon = $context->now->modify('+' . self::UPCOMING_DAYS . ' days');
        $items = [];
        foreach (array_slice($terms, 0, self::MAXIMUM_TERMS) as $term) {
            $published = $this->windows->publishedWindow(new \Domain\Shared\ValueObject\EntityId($term['id']));
            if ($published === null) {
                continue;
            }
            $definition = $published['definition'];
            $opens = self::utc($definition['opens_at']);
            $closes = self::utc($definition['closes_at']);
            $params = ['term' => $this->names->label((string) $term['id'], (string) $definition['term_code'])];
            if ($opens <= $context->now && $context->now < $closes) {
                $items[] = NextSteps::item('registration', 'registration_open', NextSteps::INFO, $params, [
                    'at' => $closes->format('Y-m-d\\TH:i:s\\Z'),
                ]);
            } elseif ($opens > $context->now && $opens <= $soon) {
                $items[] = NextSteps::item('registration', 'registration_opens', NextSteps::INFO, $params, [
                    'at' => $opens->format('Y-m-d\\TH:i:s\\Z'),
                ]);
            }
        }
        return $items;
    }

    /** Published window instants are recorded as UTC wall-clock text. */
    private static function utc(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }
}
