<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Admissions bounded context: binds the ports declared under Domain\Admissions. */
final class AdmissionsServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Admissions\Repository\ApplicationProjectionVerifier::class =>
                \Infrastructure\Projection\SqlApplicationProjectionVerifier::class,
            \Domain\Admissions\Repository\AdmissionWithdrawalRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdmissionWithdrawalRepository::class,
            \Domain\Admissions\Repository\AdmissionChangeRequestRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository::class,
            \Domain\Admissions\Repository\ApplicationRevisionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository::class,
            \Domain\Admissions\Repository\ApplicationAnswerCorrectionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlApplicationAnswerCorrectionRepository::class,
            \Domain\Admissions\Repository\ApplicationDecisionReviewRepository::class =>
                \Infrastructure\Persistence\Repository\SqlApplicationDecisionReviewRepository::class,
            \Domain\Admissions\Repository\AdmissionPolicyRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdmissionPolicyRepository::class,
            \Domain\Admissions\Repository\AdmissionCaseworkRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository::class,
            \Domain\Admissions\Repository\AdmissionUpdatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdmissionUpdatesRepository::class,
            \Domain\Admissions\Repository\ApplicationFormRepository::class =>
                \Infrastructure\Persistence\Repository\SqlApplicationFormRepository::class,
            \Domain\Admissions\Repository\AdmissionDocumentRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdmissionDocumentRepository::class,
            \Domain\Admissions\Repository\AdmissionDocumentHoldRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdmissionDocumentHoldRepository::class,
            \Domain\Admissions\Repository\DocumentRetentionReviewRepository::class =>
                \Infrastructure\Persistence\Repository\SqlDocumentRetentionReviewRepository::class,
            \Domain\Admissions\Repository\AdmissionRetentionRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAdmissionRetentionRepository::class,
            \Domain\Admissions\Service\AdmissionDocumentStorage::class =>
                \Infrastructure\Admissions\PrivateAdmissionDocumentStorage::class,
            \Domain\Admissions\Service\AdmissionDocumentArchive::class =>
                \Infrastructure\Admissions\PrivateAdmissionDocumentStorage::class,
            \Domain\Admissions\Service\AdmissionDocumentScanner::class =>
                \Infrastructure\Admissions\ClamdDocumentScanner::class,
            \Domain\Admissions\Repository\AdmissionsRepository::class =>
                \Infrastructure\Persistence\Repository\PdoAdmissionsRepository::class,
            \Domain\Admissions\Repository\SubmissionProjection::class =>
                \Infrastructure\Persistence\Repository\SqlSubmissionProjection::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Infrastructure\Admissions\S3DocumentStores::class, function () {
            return new \Infrastructure\Admissions\S3DocumentStores(
                $this->codefy->configContainer->getConfigKey('admission_documents.storage', []),
            );
        });
        $this->codefy->delegate(\Infrastructure\Admissions\PrivateAdmissionDocumentStorage::class, function () {
            return new \Infrastructure\Admissions\PrivateAdmissionDocumentStorage(
                $this->codefy->make(\Domain\Communications\Service\MessageCipher::class),
                stores: $this->codefy->make(\Infrastructure\Admissions\S3DocumentStores::class),
            );
        });
        $this->codefy->delegate(\Domain\Admissions\Service\AdmissionDocumentWorker::class, function () {
            return new \Domain\Admissions\Service\AdmissionDocumentWorker(
                $this->codefy->make(\Domain\Admissions\Repository\AdmissionDocumentRepository::class),
                $this->codefy->make(\Domain\Admissions\Repository\AdmissionsRepository::class),
                $this->codefy->make(\Domain\Admissions\Service\AdmissionDocumentStorage::class),
                $this->codefy->make(\Domain\Admissions\Service\AdmissionDocumentScanner::class),
                $this->codefy->make(\Domain\Admissions\Service\AdmissionDocumentPolicy::class),
                $this->codefy->make(\Domain\Communications\Service\MessageCipher::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->make(\Domain\Shared\Service\Clock::class),
                $this->codefy->make(\Domain\Admissions\Service\AdmissionDocumentHoldService::class),
                $this->codefy->make(\Domain\Admissions\Service\AdmissionDocumentArchive::class),
            );
        });
        $this->codefy->delegate(\Domain\Admissions\Service\AdmissionDocumentPolicy::class, function () {
            $enabled = $this->codefy->configContainer->getConfigKey('admission_documents.enabled', false) === true;
            return new \Domain\Admissions\Service\AdmissionDocumentPolicy(
                $enabled && class_exists(\finfo::class),
                (int) $this->codefy->configContainer->getConfigKey('admission_documents.retention_days', 0),
                $this->codefy->configContainer->getConfigKey('admission_documents.scanner_reviewed', false) === true,
            );
        });
    }
}
