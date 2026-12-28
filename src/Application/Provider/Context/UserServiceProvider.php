<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** User bounded context: binds the ports declared under Domain\User. */
final class UserServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\User\Repository\EmailVerificationRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEmailVerificationRepository::class,
            \Domain\User\Service\EmailVerificationPolicy::class =>
                \Infrastructure\Security\ConfiguredEmailVerificationPolicy::class,
            \Domain\User\Service\InstitutionalIdentityProvider::class =>
                \Infrastructure\Security\OpenIdInstitutionalProvider::class,
            \Domain\User\Service\InstitutionalSessionValidator::class =>
                \Domain\User\Service\InstitutionalBindingGuard::class,
            \Domain\User\Service\InstitutionalCookieIssuer::class =>
                \Infrastructure\Security\FrameworkInstitutionalCookieIssuer::class,
            \Domain\User\Repository\InstitutionalSsoSettingsRepository::class =>
                \Infrastructure\Security\SqlInstitutionalSsoSettingsRepository::class,
            \Domain\User\Repository\InstitutionalAttemptRepository::class =>
                \Infrastructure\Security\SqlInstitutionalAttemptRepository::class,
            \Domain\User\Repository\InstitutionalAccountReader::class =>
                \Infrastructure\Security\SqlInstitutionalAccountReader::class,
            \Domain\User\Service\OwnerEmailVerification::class => \Domain\User\Service\EmailVerificationService::class,
            \Domain\User\Service\VerifiedEmailRecipient::class => \Domain\User\Service\EmailVerificationService::class,
            \Domain\User\Service\OwnerEmailState::class =>
                \Domain\User\Service\EmailVerificationService::class,
            \Domain\User\Repository\AccountIdentityLookup::class =>
                \Infrastructure\Security\SqlAccountIdentityLookup::class,
            \Domain\User\Repository\SessionRetentionRepository::class =>
                \Infrastructure\Security\SqlSessionRetentionRepository::class,
            \Domain\User\Repository\LoginSessionRepository::class =>
                \Infrastructure\Security\SqlLoginSessionRepository::class,
            \Domain\User\Repository\LoginAccountStateReader::class =>
                \Infrastructure\Security\SqlLoginAccountStateReader::class,
            \Application\Http\Security\LoginCookieReader::class =>
                \Infrastructure\Security\FrameworkLoginCookieReader::class,
            \Domain\User\Repository\UserAggregateRepository::class =>
                \Infrastructure\Persistence\Repository\EventSourcedUserRepository::class,
            \Domain\User\Repository\AccountSecurityNoticeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAccountSecurityNoticeRepository::class,
            \Domain\User\Repository\SignInBrowserRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSignInBrowserRepository::class,
            \Domain\User\Service\UserProjection::class =>
                \Infrastructure\Projection\ExpressiveDbalUserProjection::class,
        ];
    }

    protected function wire(): void
    {
        // One take-once handoff per request, so a completed sign-in's sealed cookie reaches its read-back.
        $this->codefy->share(\Domain\User\Service\InstitutionalSignInHandoff::class);
        // Browser hashes are keyed with the application key, so stored rows identify no browser on their own.
        $this->codefy->delegate(\Domain\User\Service\SignInBrowsers::class, fn () =>
            new \Domain\User\Service\SignInBrowsers(
                $this->codefy->make(\Domain\User\Repository\SignInBrowserRepository::class),
                $this->codefy->make(\Domain\User\Service\AccountSecurityNotices::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->make(\Domain\Shared\Service\Clock::class),
                $this->codefy->configContainer->string('app.crypto_key', ''),
            ));
        // Auth configuration translates messages through the bootstrapped application.
        // Resolve it only when the account service is requested, after provider registration.
        $this->codefy->delegate(\Domain\User\Service\PersonAccountEditor::class, function () {
            return new \Domain\User\Service\PersonAccountEditor(
                $this->codefy->make(\Domain\Admissions\Repository\AdmissionsRepository::class),
                $this->codefy->make(\Domain\User\Repository\UserAggregateRepository::class),
                $this->codefy->make(\Domain\User\Service\UserAccountAccess::class),
                $this->codefy->make(\Domain\Shared\Security\StudentAccess::class),
                $this->codefy->make(\Domain\Audit\Repository\AuditTrail::class),
                $this->codefy->make(\Domain\Person\Service\ProfileLedger::class),
                $this->codefy->make(\Domain\Shared\EventSourcing\HistoricalEventStore::class),
                $this->codefy->make(\Domain\Person\Repository\PersonAccountRepository::class),
                $this->codefy->configContainer->integer("auth.password_min_length", 26),
            );
        });
    }
}
