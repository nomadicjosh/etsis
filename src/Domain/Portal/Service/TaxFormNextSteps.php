<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use DateInterval;
use DateTimeZone;
use Domain\Finance\Repository\TaxFormRequestRepository;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;

/**
 * 1098-T requests on the person's own student records: a request still awaiting Student Accounts, and an outcome
 * that asks the student to contact the office (a request the office marked "contact", or a completed correction
 * review whose outcome is given by the office). An outcome step is shown only for the newest request for that tax
 * year and only for CONTACT_DAYS after it was resolved, so it does not stay forever. The request records are read
 * directly (the newest ten per student record), because the owner request page records an audit entry for each
 * request it shows. Reads only: nothing is recorded.
 */
final readonly class TaxFormNextSteps
{
    public const int CONTACT_DAYS = 60;
    public const int MAXIMUM_STUDENTS = 3;

    public function __construct(private TaxFormRequestRepository $requests)
    {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        $since = $context->now->setTimezone(new DateTimeZone('UTC'))
            ->sub(new DateInterval('P' . self::CONTACT_DAYS . 'D'))->format('Y-m-d\TH:i:s\Z');
        $items = [];
        foreach (array_slice($context->students, 0, self::MAXIMUM_STUDENTS) as $student) {
            $newest = [];
            foreach (array_slice($this->requests->page($context->actor, $student), 0, 10) as $request) {
                if (
                    $request->student->value !== $student->value || $request->owner->value !== $context->actor->value
                    || $request->person->value !== $context->person->value
                ) {
                    throw new AccessDeniedException();
                }
                // The page is newest first, so the first request seen for a year is that year's newest.
                $newest[$request->year] ??= $request;
            }
            ksort($newest);
            foreach ($newest as $year => $request) {
                $params = ['year' => (string) $year];
                if ($request->status === 'open') {
                    $items[] = NextSteps::item('accounts', 'tax_form_open', NextSteps::INFO, $params);
                } elseif (
                    in_array($request->status, ['contact', 'reviewed'], true)
                    && $request->resolvedAt !== null && $request->resolvedAt >= $since
                ) {
                    $items[] = NextSteps::item('accounts', 'tax_form_contact', NextSteps::ACTION, $params);
                }
            }
        }
        return $items;
    }
}
