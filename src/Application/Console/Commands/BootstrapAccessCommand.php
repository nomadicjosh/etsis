<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Application;
use Codefy\Framework\Console\ConsoleCommand;
use Defuse\Crypto\Exception\BadFormatException;
use Defuse\Crypto\Key;
use Domain\Access\Service\BootstrapAccess;
use Domain\Access\Service\CreateFirstAdministrator;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\AccountIdentityLookup;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Question\Question;
use Throwable;

/** Deployment only. Names, email and passwords use hidden prompts rather than command arguments. */
final class BootstrapAccessCommand extends ConsoleCommand
{
    protected string $name = "sis:access:bootstrap";
    protected string $description = "Assign the first super administrator when none exists.";
    protected array $args = [
        ["user_id", "optional", "Existing user ULID; omit to select by email interactively."],
    ];
    protected array $options = [
        ['create', null, 'none', 'Create a new person/account and grant the first super role interactively.'],
    ];

    public function __construct(Application $codefy)
    {
        parent::__construct($codefy);
    }

    public function handle(): int
    {
        try {
            $value = $this->getArgument("user_id");
            if ($this->input->getOption('create')) {
                if ($value !== null || !$this->input->isInteractive()) {
                    $this->terminalError('Use --create interactively without an existing user argument.');
                    return self::INVALID;
                }
                if (!$this->createAccount()) {
                    return self::INVALID;
                }
                $this->terminalRaw(
                    'Initial person, sign-in account and super administrator created. Sign in at /login/.'
                );
                return self::SUCCESS;
            }
            if ($value === null && !$this->input->isInteractive()) {
                $this->terminalError(
                    "Provide an existing user ULID, select an existing account interactively, or use --create.",
                );
                return self::INVALID;
            }
            $user =
            $value === null ? $this->chooseAccount() : (is_string($value) ? new EntityId($value) : null);
            if ($user === null) {
                return self::INVALID;
            }
            // Resolve persistence only when explicitly executing a valid bootstrap request.
            $this->codefy->make(BootstrapAccess::class)->assignFirstAdministrator($user);
        } catch (Throwable) {
            $this->terminalError(
                "Bootstrap refused. Check the account, migrations and that no super administrator exists.",
            );
            return self::FAILURE;
        }
        $this->terminalRaw("Initial super administrator assigned. Sign in to etSIS and open /admin/.");
        return self::SUCCESS;
    }

    private function privateInput(string $prompt): mixed
    {
        $question = new Question($prompt);
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        $question->setMaxAttempts(1);
        /** @var QuestionHelper $helper */
        $helper = $this->getHelper('question');
        return $helper->ask($this->input, $this->output, $question);
    }

    private function createAccount(): bool
    {
        $key = $this->codefy->configContainer->getConfigKey('app.crypto_key');
        try {
            if (!is_string($key) || trim($key) === '') {
                throw new BadFormatException();
            }
            Key::loadFromAsciiSafeString($key);
        } catch (BadFormatException) {
            $this->terminalError(
                'Creation refused: the application encryption key is missing, unreadable or invalid. '
                . 'For a new installation without a key, run php codex generate:key:file, then retry. '
                . 'If a key already exists, restore its readability or valid original copy instead of replacing it.'
            );
            return false;
        }
        $minimum = $this->codefy->configContainer->integer('auth.password_min_length', 26);
        $this->terminalRaw(
            'Create the first administrator directly. Prospect Apply and demonstration seeding are not required.'
        );
        $given = $this->privateInput('Given name (input hidden): ');
        $family = $this->privateInput('Family name (input hidden): ');
        $email = $this->privateInput('Email (input hidden): ');
        $password = $this->privateInput('Password, at least ' . $minimum . ' characters (input hidden): ');
        $confirmation = $this->privateInput('Repeat password (input hidden): ');
        if (
            !is_string($given) || !is_string($family) || !is_string($email)
            || !is_string($password) || !is_string($confirmation)
            || trim($given) === '' || trim($family) === ''
            || strlen($email) > 191 || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false
            || mb_strlen($password) < $minimum || strlen($password) > 4096
            || str_contains($password, "\0") || !hash_equals($password, $confirmation)
        ) {
            $this->terminalError(
                'Creation refused. Use complete names, a valid email and matching passwords of the required length.'
            );
            return false;
        }
        if ($this->confirm('Create this new person/account and grant the first super administrator role?') !== true) {
            $this->terminalRaw('Bootstrap cancelled. No account or role was created.');
            return false;
        }
        $this->codefy->make(CreateFirstAdministrator::class)->create($given, $family, $email, $password);
        return true;
    }

    private function chooseAccount(): ?EntityId
    {
        $this->terminalRaw(
            "Select an existing account. For a new administrator account, cancel and run with --create.",
        );
        $question = new Question("Existing account email (input hidden): ");
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        $question->setMaxAttempts(1);
        /** @var QuestionHelper $helper */
        $helper = $this->getHelper("question");
        $email = $helper->ask($this->input, $this->output, $question);
        if (
            !is_string($email) ||
            strlen($email) > 191 ||
            filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false
        ) {
            $this->terminalError("Enter the valid email for the existing account.");
            return null;
        }
        $user = $this->codefy->make(AccountIdentityLookup::class)->forEmail(trim($email));
        if ($user === null) {
            $this->terminalError(
                "No unique local account matched. Use --create for a new administrator account.",
            );
            return null;
        }
        if ($this->confirm("Grant the first super administrator role to this existing account?") !== true) {
            $this->terminalRaw("Bootstrap cancelled. No role was changed.");
            return null;
        }
        return $user;
    }
}
