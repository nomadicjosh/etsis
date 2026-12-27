<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Person bounded context: binds the ports declared under Domain\Person. */
final class PersonServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Person\Repository\AddressBookRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAddressBookRepository::class,
            \Domain\Person\Repository\AccountSetupRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAccountSetupRepository::class,
            \Domain\Person\Repository\PersonProjectionVerifier::class =>
                \Infrastructure\Projection\SqlPersonProjectionVerifier::class,
            \Domain\Person\Repository\PersonSsnProjectionVerifier::class =>
                \Infrastructure\Projection\SqlPersonSsnProjectionVerifier::class,
            \Domain\Person\Repository\PhotoRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPhotoRepository::class,
            \Domain\Person\Service\PhotoArchive::class => \Infrastructure\Person\ZipPhotoArchive::class,
            \Domain\Person\Service\PhotoStorage::class => \Infrastructure\Person\SqlPhotoStorage::class,
            \Domain\Person\Service\PhotoProcessor::class => \Infrastructure\Person\ImagickPhotoProcessor::class,
            \Domain\Person\Service\GravatarReader::class => \Infrastructure\Person\CurlGravatarReader::class,
            \Domain\Person\Repository\EmergencyContactsRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEmergencyContactsRepository::class,
            \Domain\Person\Repository\EducationBackgroundRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEducationBackgroundRepository::class,
            \Domain\Person\Repository\ProfileUpdateRequestRepository::class =>
                \Infrastructure\Persistence\Repository\SqlProfileUpdateRequestRepository::class,
            \Domain\Person\Repository\PersonContactRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPersonContactRepository::class,
            \Domain\Person\Repository\NotificationPreferencesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlNotificationPreferencesRepository::class,
            \Domain\Person\Repository\PersonProfileRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPersonProfileRepository::class,
            \Domain\Person\Repository\PersonSsnRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPersonSsnRepository::class,
            \Domain\Person\Repository\PersonAccountRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPersonAccountRepository::class,
            \Domain\Person\Service\InstitutionalIdGenerator::class =>
                \Infrastructure\Identity\RandomInstitutionalIdGenerator::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Domain\Person\Service\PhotoPolicy::class, function () {
            $config = $this->codefy->configContainer;
            return new \Domain\Person\Service\PhotoPolicy(
                $config->getConfigKey('person_photos.enabled', false) === true
                    && class_exists(\Imagick::class) && class_exists(\finfo::class),
                $config->getConfigKey('person_photos.scanner_reviewed', false) === true,
                (int) $config->getConfigKey('person_photos.retention_days', 0),
                $config->getConfigKey('person_photos.gravatar_enabled', false) === true,
            );
        });
        $this->codefy->delegate(\Domain\Person\Service\PersonRegistrationService::class, function () {
            return new \Domain\Person\Service\PersonRegistrationService(
                $this->codefy->make(\Domain\Admissions\Repository\AdmissionsRepository::class),
                $this->codefy->make(\Domain\Person\Repository\PersonAccountRepository::class),
                $this->codefy->make(\Domain\User\Repository\UserAggregateRepository::class),
                $this->codefy->make(\Domain\Person\Service\ProfileLedger::class),
                $this->codefy->make(\Domain\Person\Repository\AccountSetupRepository::class),
                $this->codefy->make(\Domain\Shared\Security\StudentAccess::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->make(\Domain\Audit\Repository\AuditTrail::class),
                $this->codefy->make(\Domain\Shared\Service\Clock::class),
                $this->codefy->make(\Domain\Communications\Service\MessageCipher::class),
                $this->codefy->configContainer->string('app.url', ''),
                $this->codefy->configContainer->integer('auth.password_min_length', 26),
            );
        });
        $this->codefy->delegate(\Domain\Person\Service\AccountSetupService::class, function () {
            return new \Domain\Person\Service\AccountSetupService(
                $this->codefy->make(\Domain\Person\Repository\AccountSetupRepository::class),
                $this->codefy->make(\Domain\User\Repository\UserAggregateRepository::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->make(\Domain\Shared\Service\Clock::class),
                $this->codefy->make(\Domain\Communications\Service\MessageCipher::class),
                $this->codefy->make(\Domain\Communications\Service\MailTransport::class),
                $this->codefy->make(\Domain\Person\Service\ProfileLedger::class),
                $this->codefy->make(\Domain\Admissions\Repository\AdmissionsRepository::class),
                $this->codefy->make(\Domain\Shared\Security\StudentAccess::class),
                $this->codefy->make(\Domain\Audit\Repository\AuditTrail::class),
                $this->codefy->make(\Domain\User\Service\UserAccountAccess::class),
                $this->codefy->configContainer->string('app.url', ''),
                $this->codefy->configContainer->integer('auth.password_min_length', 26),
                $this->codefy->make(\Domain\Shared\Service\InstitutionIdentity::class),
            );
        });
    }
}
