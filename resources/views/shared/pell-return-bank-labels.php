<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

$source = trans('I verified the original Pell return, exact bank attempt and genuine source allocations.');
$authorize = trans('I authorize recording this exact actual bank action and any balanced liability journal.');
return [
    'kinds' => ['return_bank_settled' => trans('Record confirmed G5 bank settlement'),
        'return_bank_failed' => trans('Record actual G5 bank rejection'),
        'return_bank_recovered' => trans('Record available funds from a failed G5 return'),
        'return_bank_retry' => trans('Record an actual G5 return retry')],
    'intro' => trans('Record independently verified bank facts for this original Pell reduction. ' .
        'Bank settlement and COD acceptance require separate reconciliation. This screen does not send money.'),
    'back' => trans('Back to current recipient payments'),
    'choose' => trans('Choose an option'),
    'denied' => trans('Access changed. Private bank-action details have been cleared.'),
    'failure' => trans('Unable to complete this bank action.'),
    'original_timezone' => trans('Original institution timezone for actual bank dates'),
    'deadline' => trans('Retained original program-return deadline'),
    'grant' => trans('Original school and Pell award-year grant reference'),
    'posted_on' => trans('Current ledger posting date'),
    'timezone' => trans('Current accounting timezone'),
    'on' => trans('Actual bank action date in the original institution timezone'),
    'reference' => trans('Private institution-wide actual bank allocation or outcome reference'),
    'reference_help' => trans('Use the unique actual allocation for monetary actions. Keep shared transfer ' .
        'tracking separate. Do not enter credentials or bank account numbers.'),
    'money_help' => trans('Recovery makes actual funds available for return; retry consumes only those funds. ' .
        'Both affect the cash asset and original Pell liability without another student-account entry.'),
    'amount' => trans('Actual amount in USD'),
    'asset' => trans('Actual approved institutional cash asset'),
    'more_assets' => trans('More cash asset choices'),
    'no_assets' => trans('Configure the approved USD cash asset in the general ledger first.'),
    'method' => trans('Actual recovery method'),
    'methods' => ['bank_return' => trans('Funds actually returned by the bank'),
        'never_debited' => trans('Original amount independently confirmed never debited; correct book cash')],
    'transfer' => trans('Private actual G5 retry transfer tracking reference'),
    'evidence' => trans('Private complete actual bank inventory and requirements evidence'),
    'allocations_help' => trans('Allocate the exact amount to genuine original Pell credit liabilities. ' .
        'A retry must use specific unused recoveries. Enter zero to leave an allocation unused.'),
    'credit' => trans('Original Pell credit allocation'),
    'liability' => trans('Retained original Pell liability'),
    'available' => trans('Available from this allocation'),
    'recovery' => trans('Actual recovery record'),
    'recovered_on' => trans('Actual recovered-funds availability date'),
    'allocate' => trans('Actual amount allocated in USD'),
    'reason' => trans('Private staff reason for recording this bank action'),
    'review' => trans('Review actual bank action'),
    'confirm_help' => trans('Verify the actual date, original source and complete evidence before recording.'),
    'confirm' => trans('Confirm actual bank action record'),
    'edit' => trans('Edit bank action and review again'),
    'retry' => trans('Retry exact bank-action confirmation'),
    'uncertain' => trans('The result is uncertain. Retry this exact confirmation to recover its original receipt.'),
    'saved' => trans('Actual bank action recorded; original Pell reduction retained'),
    'receipt' => trans('Accepted bank-action receipt'),
    'amount_invalid' => trans('Enter a valid USD amount within the available allocation.'),
    'allocation_invalid' => trans('Allocate exactly the actual amount across the available original sources.'),
    'timing' => trans('Actual retry timing'),
    'timeliness' => ['within_window' => trans('Within the retained original deadline'),
        'late' => trans('After the retained original deadline; late fact preserved')],
    'current_attempt_minor' => trans('G5 amount initiated without a recorded bank failure'),
    'settled_minor' => trans('Bank-confirmed settlement on current attempts'),
    'failed_unrecovered_minor' => trans('Failed G5 amount awaiting actual fund recovery'),
    'held_minor' => trans('Recovered funds awaiting an actual G5 retry'),
    'attempt' => trans('Actual G5 bank attempt'),
    'initiated_on' => trans('Actual G5 initiation date'),
    'settled_on' => trans('Actual confirmed bank settlement date'),
    'failed_on' => trans('Actual bank failure date'),
    'recovered_minor' => trans('Actual funds recovered from this attempt'),
    'flags' => [
        'return_bank_settled' => ['source_qualified' => $source,
            'actual_outcome_qualified' => trans('I independently verified this actual bank settlement and date.'),
            'ownership_qualified' => trans('I verified the institution, original recipient and bank ownership.'),
            'qualified' => $authorize],
        'return_bank_failed' => ['source_qualified' => $source,
            'actual_outcome_qualified' => trans('I independently verified this actual bank rejection and date.'),
            'ownership_qualified' => trans('I verified the institution, original recipient and bank ownership.'),
            'qualified' => $authorize],
        'return_bank_recovered' => ['source_qualified' => $source,
            'failure_qualified' => trans('I verified the genuine retained failure of this exact bank attempt.'),
            'funds_qualified' => trans('I verified actual returned funds or never-debited cash and its availability.'),
            'allocation_qualified' => trans(
                'I verified each original liability and the complete actual bank inventory.'
            ),
            'duplicate_qualified' => trans('I verified this unique allocation has not already been recorded.'),
            'qualified' => $authorize],
        'return_bank_retry' => ['source_qualified' => $source,
            'program_year_qualified' => trans('I verified the original school, Pell program and award year.'),
            'funds_qualified' => trans('I verified these recovered funds remain actually available and unused.'),
            'actual_return_qualified' => trans('I verified this new G5 transfer was actually initiated.'),
            'allocation_qualified' => trans(
                'I verified the complete bank inventory and unique actual retry allocation.'
            ),
            'timing_qualified' => trans('I verified actual dates, retaining the original deadline and any late retry.'),
            'cod_qualified' => trans('I verified that separate downward COD reconciliation remains necessary.'),
            'qualified' => $authorize],
    ],
];
