<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Communications bounded context: binds the ports declared under Domain\Communications. */
final class CommunicationsServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Communications\Repository\NotificationEmailRepository::class =>
                \Infrastructure\Persistence\Repository\SqlNotificationEmailRepository::class,
            \Domain\Communications\Repository\CampaignRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCampaignRepository::class,
            \Domain\Communications\Repository\SmsRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSmsRepository::class,
            \Domain\Communications\Service\SmsGateway::class => \Infrastructure\Communications\TwilioSmsGateway::class,
            \Infrastructure\Communications\TwilioSmsHttp::class =>
                \Infrastructure\Communications\CurlTwilioSmsHttp::class,
            \Domain\Communications\Repository\CampaignDispatchRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCampaignDispatchRepository::class,
            \Domain\Communications\Service\CampaignDeliveryExecutor::class =>
                \Infrastructure\Communications\AuthorizedCampaignExecutor::class,
            \Domain\Communications\Service\MessageCipher::class =>
                \Infrastructure\Communications\DefuseMessageCipher::class,
            \Domain\Communications\Service\MailTransport::class =>
                \Infrastructure\Communications\ConfiguredMailTransport::class,
            \Domain\Communications\Service\CalendarMailTransport::class =>
                \Infrastructure\Communications\ConfiguredMailTransport::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Domain\Communications\Service\CampaignService::class, fn () =>
            new \Domain\Communications\Service\CampaignService(
                $this->codefy->make(\Domain\Communications\Repository\CampaignRepository::class),
                $this->codefy->make(\Domain\Communications\Service\MessageCipher::class),
                $this->codefy->make(\Domain\Communications\Service\MailTransport::class),
                $this->codefy->make(\Domain\Shared\Security\StudentAccess::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->make(\Domain\Audit\Repository\AuditTrail::class),
                $this->codefy->make(\Domain\Communications\Service\SmsCampaigns::class),
            ));
        $this->codefy->delegate(\Infrastructure\Communications\AuthorizedCampaignExecutor::class, fn () =>
            new \Infrastructure\Communications\AuthorizedCampaignExecutor(
                $this->codefy->make(\Domain\Communications\Repository\CampaignRepository::class),
                $this->codefy->make(\Domain\Communications\Repository\CampaignDispatchRepository::class),
                $this->codefy->make(\Domain\Access\Repository\AccessRepository::class),
                $this->codefy->make(\Domain\Communications\Service\MessageCipher::class),
                $this->codefy->make(\Domain\Communications\Service\MailTransport::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->make(\Domain\Audit\Repository\AuditTrail::class),
                $this->codefy->make(\Domain\Shared\Service\Clock::class),
                $this->codefy->make(\Domain\Communications\Service\SmsCampaigns::class),
            ));
    }
}
