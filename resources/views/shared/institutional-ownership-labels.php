<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Correct identity reservation'),
    'help' => trans(
        'Super administrators can correct a provider identity reserved for the wrong existing person. '
        . 'Verify both people and the exact provider issuer and subject with institutional IT. '
        . 'Email is not ownership proof.'
    ),
    'effect' => trans(
        'A matching old identity link will be removed and its provider sessions will lose access. '
        . 'The intended person receives a reservation only. Review a separate identity link before provider sign-in. '
        . 'Other links, passwords, roles and academic records are not changed.'
    ),
    'source' => trans('Person with the recorded reservation'),
    'target' => trans('Intended existing person'),
    'recorded' => trans(
        'The recorded reference is a starting point. Verify the exact disputed identity before review.'
    ),
    'provider' => trans('Identity provider'), 'google' => trans('Google Workspace'),
    'microsoft' => trans('Microsoft 365'),
    'issuer' => trans('Exact provider issuer'), 'subject' => trans('Exact subject or object ID'),
    'subject_help' => trans(
        'Use the stable Google subject or Microsoft object ID. Do not paste credentials or provider responses.'
    ),
    'search' => trans('Find the intended existing person'), 'find' => trans('Find people'),
    'more' => trans('Load more people'), 'choose' => trans('Choose an existing person'),
    'choices' => trans('Existing people are listed. Select the intended person and verify their details in review.'),
    'no_choices' => trans('No matching existing people were found. Refine the search.'),
    'evidence' => trans('Private verification evidence reference'), 'reason' => trans('Reason for this correction'),
    'verified' => trans('I independently verified both people and this provider identity.'),
    'impact' => trans('I reviewed the access impact and the need for a separate identity link.'),
    'review' => trans('Review ownership correction'), 'reviewed' => trans('Review both people and the exact identity'),
    'confirm' => trans('Confirm ownership correction'), 'revise' => trans('Revise correction'),
    'will_unlink' => trans('The matching old provider link will be removed.'),
    'no_unlink' => trans('There is no matching active old link to remove.'),
    'target_link' => trans('The intended person has another provider link. It will remain unchanged.'),
    'disabled' => trans('Sign-in is disabled for this account. This correction will not enable it.'),
    'saved' => trans(
        'The correction was accepted. Refresh to inspect current identity links. '
        . 'The intended person still needs a separately reviewed link.'
    ),
    'back' => trans('Back to identity links'), 'refresh' => trans('Refresh recovery context'),
    'loading' => trans('Loading private recovery context…'),
    'retry' => trans('Retry the same ownership confirmation'),
    'uncertain' => trans(
        'The result could not be confirmed. Retry the same confirmation to check its original receipt.'
    ),
    'stale' => trans('This review can no longer be used. Check current details and review the correction again.'),
    'denied' => trans('Recovery access is no longer available. Contact a super administrator.'),
    'failed' => trans('The recovery request could not be completed. Check the details and try again.'),
];
