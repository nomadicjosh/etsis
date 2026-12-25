<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\ServiceFee\Service\ServiceFeeService;
use Domain\Shared\Exception\AccessDeniedException;

/**
 * Application and official transcript fees the owner prepared but has not yet used: one still to pay, or one
 * paid or waived whose application or transcript request has not been submitted. A fee already applied to its
 * request is finished and never listed. Amounts and the fee's own title only; no payment references.
 */
final readonly class FeeNextSteps
{
    public function __construct(private ServiceFeeService $fees)
    {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        $page = $this->fees->page($context->person, 'owner');
        if ($page['person_id'] !== $context->person->value) {
            throw new AccessDeniedException();
        }
        $items = [];
        foreach ($page['items'] as $fee) {
            if ($fee['applied_to'] !== null || !in_array($fee['purpose'], ['application', 'transcript'], true)) {
                continue;
            }
            $target = $fee['purpose'] === 'application' ? '/portal/apply/' : '/portal/student/transcripts/';
            $link = $target . '?fee=' . $fee['fee_id'];
            // The assessment's title is the program it was prepared for.
            $params = ['program' => (string) $fee['labels']['title']];
            $remaining = (int) $fee['policy']['minor'] - (int) $fee['net_minor'];
            if (!$fee['cleared'] && !$fee['waived'] && $remaining > 0) {
                $items[] = NextSteps::item('fees', 'fee_' . $fee['purpose'] . '_unpaid', NextSteps::ACTION, $params + [
                    'amount_minor' => $remaining,
                    'currency' => (string) $fee['policy']['currency'],
                ], null, $link);
            } elseif ($fee['cleared'] || $fee['waived']) {
                $code = 'fee_' . $fee['purpose'] . '_ready';
                $items[] = NextSteps::item('fees', $code, NextSteps::ACTION, $params, null, $link);
            }
        }
        return $items;
    }
}
