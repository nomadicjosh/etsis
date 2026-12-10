const { defineConfig } = require('@playwright/test');

const interpreter = process.env.ETSIS_TEST_PHP;
if (!interpreter) throw new Error('Set ETSIS_TEST_PHP to your configured PHP 8.4+ interpreter.');
const quotedInterpreter = `'${interpreter.replaceAll("'", "'\\''")}'`;

module.exports = defineConfig({
    testDir: './tests/Browser',
    testIgnore: ['module-extension-journey.spec.cjs', 'student-booking-updates-journey.spec.cjs', 'student-workflows.spec.cjs', 'student-registration-journeys.spec.cjs',
        'student-privacy-grade-journey.spec.cjs', 'student-authentication-journeys.spec.cjs',
        'student-transcript-calculation-journey.spec.cjs', 'student-graduation-journey.spec.cjs', 'student-group-graduation-journey.spec.cjs',
        'student-transfer-journey.spec.cjs', 'student-transfer-lifecycle-journey.spec.cjs', 'student-payment-plan-journey.spec.cjs', 'student-withdrawal-finance-journey.spec.cjs', 'student-invoice-refund-journey.spec.cjs', 'student-invoice-journey.spec.cjs', 'student-institutional-grant-journey.spec.cjs', 'student-payer-link-journey.spec.cjs', 'student-payment-receipt-journey.spec.cjs', 'student-transcript-routing-journey.spec.cjs', 'student-owner-transcript-journey.spec.cjs', 'student-unofficial-record-journey.spec.cjs',
        'student-program-transition-journey.spec.cjs', 'student-advising-journey.spec.cjs',
        'student-hiatus-journey.spec.cjs', 'student-hold-follow-up-journey.spec.cjs', 'student-hold-handoff-journey.spec.cjs', 'student-hold-decisions-journey.spec.cjs', 'student-hold-placement-journey.spec.cjs', 'student-hold-initial-routing-journey.spec.cjs', 'student-hold-reads-journey.spec.cjs', 'student-hold-lists-journey.spec.cjs', 'student-office-setup-journey.spec.cjs', 'student-activity-journey.spec.cjs', 'student-program-decisions-journey.spec.cjs', 'student-cohort-journey.spec.cjs', 'student-specialization-journey.spec.cjs', 'student-specialization-requirement-journey.spec.cjs', 'student-degree-assignment-journey.spec.cjs', 'student-degree-read-journey.spec.cjs', 'student-academic-read-journey.spec.cjs', 'student-application-correction-journey.spec.cjs',
        'student-profile-journey.spec.cjs', 'student-education-journey.spec.cjs', 'student-identity-journey.spec.cjs',
        'student-admission-return-journey.spec.cjs', 'student-admission-offer-journey.spec.cjs', 'student-matriculation-journey.spec.cjs', 'student-admission-withdrawal-journey.spec.cjs', 'student-target-intake-journey.spec.cjs', 'student-admission-evidence-journey.spec.cjs', 'student-admission-casework-journey.spec.cjs', 'student-load-standing-journey.spec.cjs', 'student-final-grade-journey.spec.cjs', 'student-credit-draft-journey.spec.cjs', 'student-section-program-journey.spec.cjs', 'student-contact-time-journey.spec.cjs', 'student-subject-journey.spec.cjs', 'student-prerequisite-draft-journey.spec.cjs', 'student-graduate-policy-journey.spec.cjs', 'student-admission-policy-journey.spec.cjs', 'student-graduate-approval-journey.spec.cjs', 'student-history-check-journey.spec.cjs', 'student-prerequisite-exception-journey.spec.cjs', 'student-degree-exception-journey.spec.cjs', 'student-substitution-journey.spec.cjs', 'student-service-fee-journey.spec.cjs', 'student-academic-source-journey.spec.cjs', 'student-ceu-journey.spec.cjs'],
    workers: 1,
    fullyParallel: false,
    retries: 0,
    timeout: 60000,
    reporter: 'line',
    use: {
        baseURL: 'http://127.0.0.1:8127',
        headless: true,
        actionTimeout: 10000,
        viewport: { width: 1440, height: 1000 },
        reducedMotion: 'reduce',
        trace: 'off',
        video: 'off',
        launchOptions: {
            args: ['--disable-dev-shm-usage', '--renderer-process-limit=1', '--js-flags=--max-old-space-size=96'],
        },
    },
    webServer: {
        command: `${quotedInterpreter} -d memory_limit=128M -S 127.0.0.1:8127 -t public tests/Browser/router.php`,
        url: 'http://127.0.0.1:8127',
        reuseExistingServer: false,
        timeout: 15000,
    },
});
