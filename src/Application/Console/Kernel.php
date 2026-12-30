<?php

declare(strict_types=1);

namespace Application\Console;

use Codefy\Framework\Console\ConsoleKernel;
use Codefy\Framework\Scheduler\Schedule;
use Application\Console\Commands\MaintenanceCommand;
use Application\Console\Commands\PhpLogProbeCommand;
use Application\Provider\MaintenanceServiceProvider;
use Qubus\Exception\Data\TypeException;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Codefy\Framework\Console\ConsoleApplication;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class Kernel extends ConsoleKernel
{
    /**
     * @throws Throwable
     */
    public function handle(InputInterface $input, ?OutputInterface $output = null): int
    {
        if ($input->getFirstArgument() === PhpLogProbeCommand::NAME) {
            // The probe must be available without ordinary providers or maintenance storage.
            $console = new ConsoleApplication($this->codefy);
            $console->setAutoExit(false);
            $console->addCommand(new PhpLogProbeCommand($this->codefy));
            return $console->run($input, $output);
        }
        $mode = MaintenanceServiceProvider::mode($this->codefy);
        if ($input->getFirstArgument() === 'sis:modules') {
            $console = new ConsoleApplication($this->codefy);
            $console->setAutoExit(false);
            $console->addCommand(new \Application\Console\Commands\ModulesCommand($this->codefy));
            return $console->run($input, $output);
        }
        if ($input->getFirstArgument() === 'sis:maintenance') {
            // Recovery controls must work even when ordinary providers or the database cannot boot.
            $console = new ConsoleApplication($this->codefy);
            $console->setAutoExit(false);
            $console->addCommand(new MaintenanceCommand($this->codefy, $mode));
            return $console->run($input, $output);
        }
        if ($mode->status()->paused() && !MaintenanceCommandPolicy::permits($input)) {
            ($output ?? new ConsoleOutput())->writeln(
                'Maintenance is active or unavailable. No application work was started; retry after reopening.',
            );
            return MaintenanceCommandPolicy::PAUSED;
        }
        return parent::handle($input, $output);
    }

    public function call(string $command, array $parameters = [], bool|OutputInterface|null $outputBuffer = null): int
    {
        if (
            MaintenanceServiceProvider::mode($this->codefy)->status()->paused()
            && !MaintenanceCommandPolicy::permits(new StringInput($command))
        ) {
            if ($outputBuffer instanceof OutputInterface) {
                $outputBuffer->writeln('Maintenance is active or unavailable. No application work was started.');
            }
            return MaintenanceCommandPolicy::PAUSED;
        }
        return parent::call($command, $parameters, $outputBuffer);
    }

    /**
     * Add your custom console commands here.
     *
     * @var array<class-string<SignalableCommandInterface>|callable>
     */
    protected array $commands = [PhpLogProbeCommand::class];

    /**
     * Place all your scheduled tasks here.
     *
     * @param Schedule $schedule
     * @return void
     * @throws TypeException
     */
    protected function schedule(Schedule $schedule): void
    {
        if ($this->codefy->configContainer->getConfigKey('sis.mail_enabled', false) === true) {
            $schedule->command('sis:accounts:send-setup --apply')->everyMinute()->onlyOneInstance();
            $schedule->command('sis:accounts:email-verification --send --apply --limit=10')
                ->everyMinute()->onlyOneInstance();
            $schedule->command('sis:payments:receipts --apply --limit=1')->everyMinute()->onlyOneInstance();
            $schedule->command('sis:accounts:security-notices --apply --limit=10')->everyMinute()->onlyOneInstance();
            $schedule->command('sis:notifications:email --apply --limit=1')->everyMinute()->onlyOneInstance();
            $schedule->command('sis:advising:reminders --apply --limit=20')->everyMinute()->onlyOneInstance();
        }
        // Campaigns choose email or SMS independently; the worker rechecks each selected channel.
        $schedule->command('sis:communications:send --apply --limit=10')->everyMinute()->onlyOneInstance();
        $schedule->command('sis:meetings:sync --apply')->everyMinute()->onlyOneInstance();
        $schedule->command('sis:admissions:documents --apply --limit=1')->everyMinute()->onlyOneInstance();
        $schedule->command('sis:reports:prune --apply --limit=50')->hourly()->onlyOneInstance();
        // Lists students whose advising records are past retention for staff review; it never deletes a record.
        $schedule->command('sis:advising:retention --apply --limit=200')->hourly()->onlyOneInstance();
        // Lists people whose uploaded documents are past retention for staff review; it never deletes a document.
        $schedule->command('sis:documents:retention --apply --limit=100')->hourly()->onlyOneInstance();
        $schedule->command('sis:payments:process --apply --limit=1')->everyMinute()->onlyOneInstance();
        $schedule->command('sis:payments:prune-reviews --apply --limit=50')->hourly()->onlyOneInstance();
        $schedule->command('sis:accounts:prune-setup --apply --limit=50')->hourly()->onlyOneInstance();
        $schedule->command('sis:accounts:email-verification --prune --apply --limit=50')->hourly()->onlyOneInstance();
        $schedule->command('sis:website-forms:subscribe --apply --limit=1')->everyMinute()->onlyOneInstance();
        $schedule->command('sis:website-forms:prune --apply --limit=100')->hourly()->onlyOneInstance();
        $schedule->command('sis:reports:export --apply --limit=1')->everyMinute()->onlyOneInstance();
        $schedule->command('sis:waitlists:offers --apply --limit=100')->everyMinute()->onlyOneInstance();
        // Hourly, verify every section with waiting requests and correct any recorded scheduling facts.
        $schedule->command('sis:waitlists:offers --apply --limit=100 --every-section')->hourly()->onlyOneInstance();
        // After a term's census day ends, records census enrollment in batches; idle runs only check for due terms.
        $schedule->command('sis:census:snapshot --apply --limit=100')->everyMinute()->onlyOneInstance();
        // After a grade or credit correction, opens office reviews of GPA standing it affects; never changes standing.
        $schedule->command('sis:standing:correction-reviews --apply --limit=50')->everyMinute()->onlyOneInstance();
        // Daily online encrypted backup and optional bundle-aware retention, when an operator sets their times.
        // The scheduler does not run during maintenance; quiesced captures are run by hand then.
        $backupAt = $this->codefy->configContainer->getConfigKey('backups.schedule', '');
        if (is_string($backupAt) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $backupAt) === 1) {
            $schedule->command('sis:backup --action=capture --online')->dailyAt($backupAt)->onlyOneInstance(3600);
        }
        $retentionAt = $this->codefy->configContainer->getConfigKey('backups.retention_at', '');
        if (is_string($retentionAt) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $retentionAt) === 1) {
            $schedule->command('sis:backup --action=retention --apply --scheduled')
                ->dailyAt($retentionAt)->onlyOneInstance(3600);
        }
        // $schedule->command('queue:run')->everyMinute()->onlyOneInstance();
    }

    /**
     * Place all your commands here that need to be registered
     * to your application.
     *
     * @return void
     */
    protected function commands(): void
    {
        $this->load();
        foreach ($this->codefy->make(\Application\Modules\ModuleRuntime::class)->consoleCommands() as $command) {
            $this->registerCommand($command);
        }
    }
}
