<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Runs the connector's contact privacy code in the isolated sandbox with fictional accounts. */
final class MoodleContactPrivacyConnectorTest extends TestCase
{
    #[DataProvider('cases')]
    public function testHidesContactDetailsOnlyWhenEnabledAndKeepsCourseAccess(string $case, array $expected): void
    {
        $process = new Process([
            PHP_BINARY,
            '-d',
            'xdebug.mode=off',
            dirname(__DIR__, 2) . '/Support/MoodleProvisioningSandbox.php',
            $case,
        ]);
        $process->setTimeout(8);
        $process->mustRun();
        $data = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        foreach ($expected as $key => $value) {
            self::assertSame($value, $data[$key], $case . ' ' . $key);
        }
        // The account, its sign-in email, course access and other files are never changed.
        self::assertSame('fictional@example.invalid', $data['email']);
        self::assertSame(1, $data['enrollments']);
        self::assertSame(1, $data['other_files']);
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function cases(): array
    {
        $hidden = ['maildisplay' => 0, 'phone1' => '', 'phone2' => '', 'picture' => 0, 'icons' => 0];
        $kept = ['maildisplay' => 2, 'phone1' => '555-0100', 'phone2' => '555-0101', 'picture' => 7, 'icons' => 1];
        return [
            'applied' => ['privacy_apply', ['status' => 'hidden', 'refused' => false, 'events' => 1] + $hidden],
            'retry changes nothing more' => ['privacy_retry', ['status' => 'hidden', 'events' => 1] + $hidden],
            'section sync off' => ['privacy_disabled', ['refused' => true, 'events' => 0] + $kept],
            'missing capability' => ['privacy_denied', ['refused' => true] + $kept],
            'site administrator' => ['privacy_admin', ['refused' => true] + $kept],
            'other installation' => ['privacy_instance', ['refused' => true] + $kept],
            'unexpected field' => ['privacy_extra', ['refused' => true] + $kept],
        ];
    }
}
