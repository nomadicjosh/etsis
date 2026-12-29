<?php

declare(strict_types=1);

namespace Infrastructure\Communications;

use Codefy\Framework\Support\CodefyMailer;
use DomainException;
use Domain\Communications\Service\CalendarMailTransport;
use Domain\Communications\Service\MailTransport;
use Domain\Shared\ValueObject\EntityId;
use Qubus\Config\ConfigContainer;
use Throwable;

final readonly class ConfiguredMailTransport implements MailTransport, CalendarMailTransport
{
    public function __construct(private ConfigContainer $config)
    {
    }

    public function assertReady(): void
    {
        if (
            $this->config->getConfigKey('sis.mail_enabled', false) !== true
            || $this->config->getConfigKey('mailer.debug', false) !== false
        ) {
            throw new DomainException('Live delivery is disabled or mail debugging is enabled.');
        }
        $from = $this->config->getConfigKey('sis.mail_from', '');
        if (!is_string($from) || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('A valid institutional sender is required.');
        }
    }

    public function send(
        EntityId $delivery,
        #[\SensitiveParameter] string $recipient,
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body
    ): void {
        $this->assertReady();
        $from = $this->config->getConfigKey('sis.mail_from', '');
        try {
            $sent = new CodefyMailer($this->config)->withFrom($from)->withTo($recipient)->withSubject($subject)
                ->withHtml(false)->withBody($body)->withCustomHeader('X-SIS-Delivery-ID', $delivery->value)->send();
            if (!$sent) {
                throw new DomainException('Delivery could not be confirmed.');
            }
        } catch (Throwable) {
            // Do not retain upstream errors containing addresses, message text, or credentials.
            throw new DomainException('Delivery could not be confirmed.');
        }
    }

    /**
     * The mailer attaches files by path, so the calendar is written to an anonymous temporary file that is removed
     * as soon as the handoff ends, whatever its outcome.
     */
    public function sendWithCalendar(
        EntityId $delivery,
        #[\SensitiveParameter] string $recipient,
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
        #[\SensitiveParameter] string $calendar,
        string $filename,
    ): void {
        $this->assertReady();
        if (!preg_match('/\A[a-z0-9][a-z0-9-]{0,60}\.ics\z/', $filename) || strlen($calendar) > 2097152) {
            throw new DomainException('Use a bounded calendar attachment.');
        }
        $from = $this->config->getConfigKey('sis.mail_from', '');
        $file = tmpfile();
        if ($file === false) {
            throw new DomainException('Delivery could not be confirmed.');
        }
        try {
            $path = stream_get_meta_data($file)['uri'] ?? '';
            if (!is_string($path) || $path === '' || fwrite($file, $calendar) !== strlen($calendar) || !fflush($file)) {
                throw new DomainException('Delivery could not be confirmed.');
            }
            $sent = new CodefyMailer($this->config)->withFrom($from)->withTo($recipient)->withSubject($subject)
                ->withHtml(false)->withBody($body)->withAttachment($path, $filename, 'base64', 'text/calendar')
                ->withCustomHeader('X-SIS-Delivery-ID', $delivery->value)->send();
            if (!$sent) {
                throw new DomainException('Delivery could not be confirmed.');
            }
        } catch (Throwable) {
            // Do not retain upstream errors containing addresses, message text, or credentials.
            throw new DomainException('Delivery could not be confirmed.');
        } finally {
            fclose($file);
        }
    }
}
