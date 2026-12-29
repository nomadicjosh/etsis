<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Admissions\Service\AdmissionCaseworkService;
use Domain\Admissions\Service\AdmissionDocumentService;
use Domain\Portal\Repository\CampusRepository;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;

/**
 * Applicant next steps from the same owner read the applicant's own guidance uses: offers to answer,
 * checklist items still requested and office replies. Staff notes are never part of that read. The guidance
 * only links to an application fee assessment without saying whether it is paid, so no fee item is made.
 * Uploaded files that failed the safety scan come from the applicant's own document list and are counted, never named.
 */
final readonly class ApplicationNextSteps
{
    /** Open applications summarized per read; the Applications page lists every application. */
    public const int MAXIMUM_APPLICATIONS = 3;
    public const int MAXIMUM_CHECKLIST_ITEMS = 5;

    public function __construct(
        private CampusRepository $repository,
        private AdmissionCaseworkService $casework,
        private TermNames $names,
        private AdmissionDocumentService $documents,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        $page = $this->repository->applications($context->actor);
        if ($page['person_id'] !== $context->person->value) {
            throw new AccessDeniedException();
        }
        $open = array_values(array_filter(
            $page['items'],
            static fn(array $row): bool => in_array($row['status'], ['submitted', 'accepted'], true),
        ));
        $items = [];
        foreach (array_slice($open, 0, self::MAXIMUM_APPLICATIONS) as $row) {
            array_push($items, ...$this->application($row));
        }
        return $items;
    }

    /** @return list<array<string, mixed>> */
    private function application(array $row): array
    {
        $view = $this->casework->applicant(new EntityId($row['id']));
        if ($view['application_id'] !== $row['id']) {
            throw new AccessDeniedException();
        }
        $params = [
            'program' => (string) ($row['program_code'] ?? ''),
            'term' => $this->names->label(
                isset($row['entry_term_id']) ? (string) $row['entry_term_id'] : null,
                (string) ($row['term_code'] ?? ''),
            ),
        ];
        $status = $view['application_status'];
        if ($status === 'unverified') {
            return [NextSteps::item('applications', 'application_unverified', NextSteps::INFO, $params)];
        }
        $items = [];
        $offer = $view['offer_status'] ?? null;
        if ($status === 'accepted' && $offer === 'pending') {
            $respondBy = is_string($view['offer_respond_by'] ?? null) ? ['at' => $view['offer_respond_by']] : null;
            $priority = $respondBy === null ? NextSteps::ACTION : NextSteps::DEADLINE;
            $items[] = NextSteps::item('applications', 'application_offer', $priority, $params, $respondBy);
        } elseif ($status === 'accepted' && $offer === 'expired') {
            $items[] = NextSteps::item('applications', 'application_offer_expired', NextSteps::ACTION, $params);
        }
        if (!empty($view['correction_replied']) || !empty($view['answer_correction_replied'])) {
            $items[] = NextSteps::item('applications', 'application_reply', NextSteps::INFO, $params);
        }
        if ($status === 'submitted') {
            $requested = array_values(array_filter(
                $view['items'] ?? [],
                static fn(array $item): bool => ($item['needed'] ?? false) === true
                    && ($item['status'] ?? null) === 'pending',
            ));
            foreach (array_slice($requested, 0, self::MAXIMUM_CHECKLIST_ITEMS) as $item) {
                $due = is_string($item['due_on'] ?? null) && $item['due_on'] !== '' ? ['on' => $item['due_on']] : null;
                $items[] = NextSteps::item(
                    'applications',
                    'application_item',
                    $due === null ? NextSteps::ACTION : NextSteps::DEADLINE,
                    $params + ['item' => (string) $item['label']],
                    $due,
                );
            }
            if (!empty($view['correction_pending'])) {
                $items[] = NextSteps::item('applications', 'application_request_pending', NextSteps::INFO, $params);
            }
            $rejected = $this->rejectedDocuments($row['id'], $params);
            if ($rejected !== null) {
                $items[] = $rejected;
            }
            if ($items === []) {
                $items[] = NextSteps::item('applications', 'application_in_review', NextSteps::INFO, $params);
            }
        } elseif ($status === 'accepted') {
            $rejected = $this->rejectedDocuments($row['id'], $params);
            if ($rejected !== null) {
                $items[] = $rejected;
            }
        }
        return $items;
    }

    /**
     * Files the applicant can see that failed the safety scan and were not followed by a newer upload, as one item
     * for the application. When uploads are unavailable the step says to contact admissions instead.
     *
     * @param array<string, string> $params
     * @return array<string, mixed>|null
     */
    private function rejectedDocuments(string $application, array $params): ?array
    {
        $list = $this->documents->listing(new EntityId($application), false);
        if ($list['application_id'] !== $application || $list['channel'] !== 'owner') {
            throw new AccessDeniedException();
        }
        $latest = null;
        foreach ($list['items'] as $file) {
            if ($file['status'] !== 'rejected' && ($latest === null || $file['created_at'] > $latest)) {
                $latest = $file['created_at'];
            }
        }
        $count = count(array_filter(
            $list['items'],
            static fn(array $file): bool => $file['status'] === 'rejected'
                && ($latest === null || $file['created_at'] > $latest),
        ));
        if ($count === 0) {
            return null;
        }
        $suffix = $list['enabled'] === true ? '' : '_contact';
        $code = 'application_document' . ($count > 1 ? 's' : '') . '_rejected' . $suffix;
        return NextSteps::item('applications', $code, NextSteps::ACTION, $params + ['count' => $count]);
    }
}
