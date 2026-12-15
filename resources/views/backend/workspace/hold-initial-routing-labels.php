<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Check recorded assignment' => trans(
        'Check recorded assignment',
    ),
    'Checking the original office assignment…' => trans(
        'Checking the original office assignment…',
    ),
    'The original assignment could not be verified. Check again or compare current routing.' => trans(
        'The original assignment could not be verified. Check again or compare current routing.',
    ),
    'active' => trans('active'),
    'scheduled' => trans('scheduled'),
    'ended' => trans('ended'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Wait for the routing request before changing or leaving this task.' => trans('Wait for the routing request before changing or leaving this task.'),
    'Assign owning office' => trans('Assign owning office'),
    'EARLIER UNASSIGNED HOLD' => trans('EARLIER UNASSIGNED HOLD'),
    'Back to restriction' => trans('Back to restriction'),
    'Current hold routing' => trans('Current hold routing'),
    'Current owning office' => trans('Current owning office'),
    'Not assigned' => trans('Not assigned'),
    'Current state' => trans('Current state'),
    'Starts' => trans('Starts'),
    'Ends' => trans('Ends'),
    'Open-ended' => trans('Open-ended'),
    'Severity' => trans('Severity'),
    'Staff registration' => trans('Staff registration'),
    'Blocked when active' => trans('Blocked when active'),
    'Not blocked by this hold' => trans('Not blocked by this hold'),
    'Acknowledged initial routing' => trans('Acknowledged initial routing'),
    'Office assigned.' => trans('Office assigned.'),
    'Submitted office: {name}' => trans('Submitted office: {name}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This acknowledgement applies to the received routing save. Current routing is read separately.' => trans('This acknowledgement applies to the received routing save. Current routing is read separately.'),
    'Retry routing read' => trans('Retry routing read'),
    'Resume routing draft' => trans('Resume routing draft'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Reading current hold routing and administrative office choices…' => trans('Reading current hold routing and administrative office choices…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Later office or hold decisions remain intact. This read submits no routing request.' => trans('Later office or hold decisions remain intact. This read submits no routing request.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Routing could not be read. Retry only the read; your draft and any acknowledgement are retained.' => trans('Routing could not be read. Retry only the read; your draft and any acknowledgement are retained.'),
    'Earlier office unavailable' => trans('Earlier office unavailable'),
    'Your unfinished routing' => trans('Your unfinished routing'),
    'Proposed office: {name}' => trans('Proposed office: {name}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This hold already has an owning office. Initial routing is unavailable; review current details for a separately reviewed handoff.' => trans('This hold already has an owning office. Initial routing is unavailable; review current details for a separately reviewed handoff.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The hold is still unassigned. Adopting this source does not submit a routing request.' => trans('The hold is still unassigned. Adopting this source does not submit a routing request.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'A current read cannot identify which request assigned an office or establish whether your reason was recorded. No original-request receipt is inferred.' => trans('A current read cannot identify which request assigned an office or establish whether your reason was recorded. No original-request receipt is inferred.'),
    'Use current unassigned source and keep my draft' => trans('Use current unassigned source and keep my draft'),
    'Compare current routing' => trans('Compare current routing'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current routing checked. Your proposed office and reason are retained.' => trans('Current routing checked. Your proposed office and reason are retained.'),
    'Choose an owning office' => trans('Choose an owning office'),
    'Earlier office is no longer available' => trans('Earlier office is no longer available'),
    'Owning office' => trans('Owning office'),
    'Routing reason' => trans('Routing reason'),
    'Choose a current active office.' => trans('Choose a current active office.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter up to ten thousand characters without control characters.' => trans('Enter up to ten thousand characters without control characters.'),
    'Assigning the current responsible office…' => trans('Assigning the current responsible office…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The routing save was refused. Compare current routing before another save; your draft is retained.' => trans('The routing save was refused. Compare current routing before another save; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The routing result is unknown. Compare current routing before another save; your draft is retained.' => trans('The routing result is unknown. Compare current routing before another save; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Assign only the current responsible office for this earlier unassigned hold. Its original office remains unknown. Dates, registration effects and earlier history stay intact.' => trans('Assign only the current responsible office for this earlier unassigned hold. Its original office remains unknown. Dates, registration effects and earlier history stay intact.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'An owning office is already assigned. Use the separate reviewed handoff to move this hold.' => trans('An owning office is already assigned. Use the separate reviewed handoff to move this hold.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No active office is available for initial routing. Your draft is retained.' => trans('No active office is available for initial routing. Your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Compare current routing before submitting another request.' => trans('Compare current routing before submitting another request.'),
];
