<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use DateTimeZone;
use Domain\Aid\Repository\AidRepository;
use Domain\Aid\Repository\SapOutcomeRepository;
use Domain\Aid\Service\AidService;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;

/**
 * Financial aid on the person's own student records: an institutional aid offer still awaiting their decision (with
 * its response date), and satisfactory academic progress (SAP) notices that were neither delivered nor acknowledged.
 *
 * Offers are found through the routing headers and opened with the owner's own package read, which records nothing,
 * for at most MAXIMUM_OFFERS offers per student record. SAP notices are only counted from the reconstructible routing
 * projection, because the owner's SAP list records an audit entry for each outcome it shows; the student opens the
 * notice itself on Degree progress. Reads only: nothing is recorded.
 */
final readonly class AidNextSteps
{
    public const int MAXIMUM_STUDENTS = 3;
    public const int MAXIMUM_OFFERS = 3;
    private const string SAP_LINK = '/portal/student/progress/';

    public function __construct(
        private AidRepository $packages,
        private AidService $aid,
        private SapOutcomeRepository $outcomes,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        $today = $context->now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
        $items = [];
        $notices = 0;
        foreach (array_slice($context->students, 0, self::MAXIMUM_STUDENTS) as $student) {
            foreach ($this->packages->offeredPackages($student, self::MAXIMUM_OFFERS) as $row) {
                $package = $this->aid->show(new EntityId($row['id']), 'owner');
                $definition = $package['definition'] ?? null;
                if (
                    !is_array($definition) || ($package['id'] ?? null) !== $row['id']
                    || ($definition['account_id'] ?? $row['account_id']) !== $row['account_id']
                ) {
                    throw new AccessDeniedException();
                }
                if (($definition['status'] ?? null) !== 'offered') {
                    continue;
                }
                $deadline = is_string($definition['deadline'] ?? null) ? $definition['deadline'] : null;
                $params = [
                    'title' => (string) ($definition['title'] ?? ''),
                    'term' => (string) ($package['term_code'] ?? ''),
                ];
                if ($deadline !== null && $deadline < $today) {
                    $items[] = NextSteps::item('aid', 'aid_offer_expired', NextSteps::ACTION, $params);
                } elseif ($deadline !== null) {
                    $items[] = NextSteps::item('aid', 'aid_offer', NextSteps::DEADLINE, $params, ['on' => $deadline]);
                } else {
                    $items[] = NextSteps::item('aid', 'aid_offer', NextSteps::ACTION, $params);
                }
            }
            $notices += $this->outcomes->pendingNoticeCount($student);
        }
        if ($notices === 1) {
            $items[] = NextSteps::item('aid', 'sap_notice', NextSteps::ACTION, [], null, self::SAP_LINK);
        } elseif ($notices > 1) {
            $items[] = NextSteps::item('aid', 'sap_notices', NextSteps::ACTION, ['count' => $notices], null, self::SAP_LINK);
        }
        return $items;
    }
}
