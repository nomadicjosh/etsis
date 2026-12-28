<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Lms bounded context: binds the ports declared under Domain\Lms. */
final class LmsServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Lms\Repository\MoodleGradeImportRepository::class =>
                \Infrastructure\Lms\SqlMoodleGradeImportRepository::class,
            \Domain\Lms\Service\MoodleGradeImportPolicy::class =>
                \Infrastructure\Lms\ConfiguredMoodleGradeImportPolicy::class,
            \Domain\Lms\Service\MoodleGradeGateway::class => \Infrastructure\Lms\RestMoodleGateway::class,
            \Domain\Lms\Repository\MoodleCategoryRepository::class =>
                \Infrastructure\Lms\SqlMoodleCategoryRepository::class,
            \Domain\Lms\Repository\MoodleCourseRequestRepository::class =>
                \Infrastructure\Lms\SqlMoodleCourseRequestRepository::class,
            \Domain\Lms\Service\MoodleAutomationPolicy::class =>
                \Infrastructure\Lms\ConfiguredMoodleSectionSyncPolicy::class,
            \Domain\Lms\Repository\MoodleSectionRepository::class =>
                \Infrastructure\Lms\SqlMoodleSectionRepository::class,
            \Domain\Lms\Service\MoodleSectionGateway::class => \Infrastructure\Lms\RestMoodleGateway::class,
            \Domain\Lms\Service\MoodleContactPrivacyGateway::class =>
                \Infrastructure\Lms\RestMoodleContactPrivacyGateway::class,
            \Domain\Lms\Service\MoodleContactPrivacyPolicy::class =>
                \Infrastructure\Lms\SqlMoodleContactPrivacyPolicy::class,
            \Domain\Lms\Repository\MoodleContactPrivacyRepository::class =>
                \Infrastructure\Lms\SqlMoodleContactPrivacyRepository::class,
            \Domain\Lms\Service\MoodleSectionSyncPolicy::class =>
                \Infrastructure\Lms\ConfiguredMoodleSectionSyncPolicy::class,
            \Domain\Lms\Repository\MoodleLaunchRepository::class =>
                \Infrastructure\Lms\SqlMoodleLaunchRepository::class,
            \Domain\Lms\Service\MoodleLaunchPolicy::class => \Infrastructure\Lms\ConfiguredMoodleLaunchPolicy::class,
            \Application\Http\Security\MoodleSessionChannel::class =>
                \Infrastructure\Lms\SignedMoodleSessionChannel::class,
            \Domain\Lms\Repository\MoodleProvisioningQueue::class =>
                \Infrastructure\Lms\SqlMoodleProvisioningQueue::class,
            \Domain\Lms\Service\MoodleAccountProvisioner::class => \Infrastructure\Lms\RestMoodleGateway::class,
            \Domain\Lms\Service\MoodleAccountReceiptReader::class => \Infrastructure\Lms\RestMoodleGateway::class,
            \Domain\Lms\Repository\MoodleAccountRequestRepository::class =>
                \Infrastructure\Lms\SqlMoodleAccountRequestRepository::class,
            \Domain\Lms\Repository\MoodleAccountDefaults::class => \Infrastructure\Lms\SqlMoodleAccountDefaults::class,
            \Domain\Lms\Service\MoodleAccountRequestPolicy::class =>
                \Infrastructure\Lms\ConfiguredMoodleAccountRequestPolicy::class,
            \Domain\Lms\Repository\MoodlePersonLinkRepository::class =>
                \Infrastructure\Lms\SqlMoodlePersonLinkRepository::class,
            \Domain\Lms\Service\MoodleBoundRecordReader::class => \Infrastructure\Lms\RestMoodleGateway::class,
            \Domain\Lms\Repository\MoodleBindingRepository::class =>
                \Infrastructure\Lms\SqlMoodleBindingRepository::class,
            \Domain\Lms\Service\MoodleInstanceReader::class => \Infrastructure\Lms\RestMoodleGateway::class,
            \Domain\Lms\Service\MoodleRecordReader::class => \Infrastructure\Lms\RestMoodleGateway::class,
            \Domain\Lms\Service\MoodleConnectionProbe::class => \Infrastructure\Lms\RestMoodleGateway::class,
        ];
    }
}
