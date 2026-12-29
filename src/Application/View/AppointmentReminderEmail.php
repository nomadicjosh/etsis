<?php

declare(strict_types=1);

namespace Application\View;

use Application\Service\CampusCalendarLinks;
use DateTimeImmutable;
use DateTimeZone;
use Domain\Advising\Service\AppointmentReminderComposer;
use Domain\Shared\Service\InstitutionIdentity;
use Domain\Shared\ValueObject\ZoneName;

use function Codefy\Framework\Helpers\trans;

/**
 * The reminder email for a scheduled advising appointment: when it is, with the time zone named in full, who it is
 * with, and where to see the details or cancel. Appointment wording and history stay in the portal, because they can
 * hold a reason rather than meeting details. The attached calendar file is the same event the owner's calendar
 * download gives (same identity and revision), so calendar programs update one entry instead of adding another.
 */
final readonly class AppointmentReminderEmail implements AppointmentReminderComposer
{
    public const string FILENAME = 'advising-appointment.ics';

    public function __construct(private CampusCalendarLinks $links, private ?InstitutionIdentity $institution = null)
    {
    }

    public function compose(#[\SensitiveParameter] array $appointment, string $hostName): array
    {
        $time = $appointment['time'];
        $zone = new DateTimeZone($time['timezone']);
        $start = new DateTimeImmutable($time['starts_at'])->setTimezone($zone);
        $end = new DateTimeImmutable($time['ends_at'])->setTimezone($zone);
        $link = $this->links->timetable();
        $institution = $this->institution?->name();
        $institution = $institution === null ? null : trim((string) preg_replace('/\s+/u', ' ', $institution));
        $when = strtr(trans('{date}, {start} to {end} {zone}'), [
            '{date}' => $start->format('l, F j, Y'),
            '{start}' => $start->format('g:i a'),
            '{end}' => $end->format('g:i a'),
            '{zone}' => ZoneName::of($start),
        ]);
        $subject = $institution === null || $institution === ''
        ? strtr(trans('Reminder: advising appointment on {date}'), ['{date}' => $start->format('M j')])
        : strtr(trans('Reminder from {institution}: advising appointment on {date}'), [
                '{institution}' => $institution,
                '{date}' => $start->format('M j'),
            ]);
        $body = implode("\n\n", [
            strtr(trans('This is a reminder of your advising appointment with {advisor}.'), ['{advisor}' => $hostName]),
            strtr(trans('When: {when}'), ['{when}' => $when]),
            trans('To see the meeting details or cancel the appointment, sign in and open My timetable:') . "\n"
                . $link,
            trans('To change the time, cancel this appointment and book another time, or contact your advisor.'),
            trans('A calendar file is attached so you can add the appointment to your calendar.'),
        ]) . "\n";
        $calendar = new CalendarDocument()->render([[
            'uid' => hash('sha256', 'advising-appointment:' . $appointment['owner_user_id'] . ':' . $appointment['id']),
            'version' => (int) $appointment['version'] + 1,
            'updated_at' => $appointment['updated_at'],
            'starts_at' => $time['starts_at'],
            'ends_at' => $time['ends_at'],
            'title' => trans('Advising appointment'),
            'description' => trans('Check My timetable for the meeting details and any changes.'),
            'location' => '',
            'url' => $link,
            'status' => 'CONFIRMED',
        ]], trans('Advising appointment'), private: true, publish: true);
        return ['subject' => $subject, 'body' => $body, 'calendar' => $calendar, 'filename' => self::FILENAME];
    }
}
