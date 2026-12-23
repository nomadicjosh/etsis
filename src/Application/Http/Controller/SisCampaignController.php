<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\View\ActorNames;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Communications\Command\CancelCampaignDeliveryCommand;
use Domain\Communications\Command\ConfirmCampaignDeliveryCommand;
use Domain\Communications\Command\ConfirmCampaignDeliveryDecisionCommand;
use Domain\Communications\Command\CreateCampaignCommand;
use Domain\Communications\Command\CreateCampaignTemplateCommand;
use Domain\Communications\Command\DraftCampaignFromTemplateCommand;
use Domain\Communications\Command\EditCampaignCommand;
use Domain\Communications\Command\PauseCampaignCommand;
use Domain\Communications\Command\QueueCampaignCommand;
use Domain\Communications\Command\RetireCampaignTemplateCommand;
use Domain\Communications\Command\ReviewCampaignTemplateCommand;
use Domain\Communications\Enum\CampaignChannel;
use Domain\Communications\Enum\DeliveryReviewDecision;
use Domain\Communications\Enum\RecordRecipientSource;
use Domain\Communications\Enum\TemplateLibraryScope;
use Domain\Communications\Query\CampaignDeliveryDecisionQuery;
use Domain\Communications\Query\CampaignDeliveryProgressQuery;
use Domain\Communications\Query\CampaignDeliverySetupQuery;
use Domain\Communications\Query\CampaignQuery;
use Domain\Communications\Query\CampaignRecipientChoicesQuery;
use Domain\Communications\Query\CampaignRecordRecipientQuery;
use Domain\Communications\Query\CampaignStudentRecipientsQuery;
use Domain\Communications\Query\CampaignTemplatesQuery;
use Domain\Communications\Query\CreatedCampaignQuery;
use Domain\Communications\Query\QueuedCampaignQuery;
use Domain\Communications\Query\ReviewCampaignDeliveryDecisionQuery;
use Domain\Communications\Query\ReviewCampaignDeliveryQuery;
use Domain\Communications\Query\ReviewCampaignRecipientsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisCampaignController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private ActorNames $names,
    ) {
    }

    public function create(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $channel = $this->channel($f);
        $id = EntityId::generate();
        $this->commands->execute(new CreateCampaignCommand($id, $f->text('subject'), $f->bodyText('body'), $channel));
        $campaign = $this->queries->execute(new CreatedCampaignQuery($id, 'draft'));

        return new JsonResponse([
            'id' => $campaign['id'], 'status' => $campaign['status'], 'version' => $campaign['version'],
            'channel' => $channel->value,
        ], 201);
    }

    public function edit(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new EditCampaignCommand(
            new EntityId($id),
            $f->text('subject'),
            $f->bodyText('body'),
            $f->integer('version')
        ));

        return new JsonResponse(['status' => 'saved']);
    }

    public function createTemplate(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $subject = $f->text('subject');
        $body = $f->bodyText('body');
        $id = EntityId::generate();
        $this->commands->execute(new CreateCampaignTemplateCommand($id, $subject, $body, $this->channel($f)));
        $template = $this->queries->execute(new CreatedCampaignQuery($id, 'template'));
        return new JsonResponse(['id' => $template['id'], 'status' => $template['status']], 201);
    }

    public function templates(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $scope = TemplateLibraryScope::tryFrom($f->optionalText('scope', 20) ?? 'mine')
        ?? throw new InvalidArgumentException('Choose a template library.');
        return new JsonResponse($this->queries->execute(new CampaignTemplatesQuery($scope, $f->optionalId('after'))));
    }

    public function reviewTemplate(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(
            new ReviewCampaignTemplateCommand(new EntityId($id), $f->integer('version'), $f->text('action', 8))
        );
        return new JsonResponse(['status' => 'saved']);
    }

    public function draftFromTemplate(ServerRequest $request, string $id): ResponseInterface
    {
        $version = FormInput::from($request)->integer('version');
        $draft = EntityId::generate();
        $this->commands->execute(new DraftCampaignFromTemplateCommand(new EntityId($id), $version, $draft));
        $created = $this->queries->execute(new CreatedCampaignQuery($draft, 'draft'));
        return new JsonResponse(['id' => $created['id'], 'status' => $created['status']], 201);
    }

    public function retireTemplate(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(
            new RetireCampaignTemplateCommand(new EntityId($id), $f->integer('version'), $f->requiredBoolean('retired'))
        );
        return new JsonResponse(['status' => 'saved']);
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CampaignQuery(new EntityId($id))));
    }

    public function queue(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $campaign = new EntityId($id);
        $recipients = $this->recipients($f);
        $version = $f->integer('version');
        $this->commands->execute(new QueueCampaignCommand(
            $campaign,
            $recipients,
            $version,
            $f->optionalText('sms_review', 32768)
        ));
        $deliveries = $this->queries->execute(new QueuedCampaignQuery($campaign, $recipients, $version));

        return new JsonResponse(['delivery_ids' => array_map(
            static fn (EntityId $d): string => $d->value,
            $deliveries
        )]);
    }

    public function recipientChoices(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(
            new CampaignRecipientChoicesQuery($f->search('search', 80), $f->optionalId('after'))
        ));
    }

    public function recordRecipient(string $source, string $id): ResponseInterface
    {
        $context = RecordRecipientSource::tryFrom($source)
        ?? throw new InvalidArgumentException('Choose a supported message source.');
        return new JsonResponse($this->queries->execute(new CampaignRecordRecipientQuery($context, new EntityId($id))));
    }

    public function studentRecipients(ServerRequest $request): ResponseInterface
    {
        $students = array_map(
            static fn (FormInput $student): EntityId => $student->id('student_id'),
            FormInput::from($request)->items('students', 25)
        );
        return new JsonResponse($this->queries->execute(new CampaignStudentRecipientsQuery($students)));
    }

    public function reviewRecipients(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewCampaignRecipientsQuery(
            new EntityId($id),
            $this->recipients($f),
            $f->integer('version')
        )));
    }

    /** @return list<EntityId> */
    private function recipients(FormInput $f): array
    {
        return array_map(static fn(FormInput $r): EntityId => $r->id('user_id'), $f->items('recipients'));
    }

    public function pause(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(
            new PauseCampaignCommand(new EntityId($id), FormInput::from($request)->boolean('pause', true))
        );

        return new JsonResponse(['status' => 'changed']);
    }

    public function deliverySetup(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CampaignDeliverySetupQuery(new EntityId($id))));
    }

    public function deliveryReview(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewCampaignDeliveryQuery(
            new EntityId($id),
            $f->optionalText('send_at', 16),
            $f->optionalText('timezone', 80)
        )));
    }

    public function deliveryConfirm(ServerRequest $request, string $id): ResponseInterface
    {
        $campaign = new EntityId($id);
        $this->commands->execute(new ConfirmCampaignDeliveryCommand(
            $campaign,
            FormInput::from($request)->text('review_token', 262144)
        ));
        return new JsonResponse($this->queries->execute(new CampaignDeliveryProgressQuery($campaign)), 202);
    }

    public function deliveryProgress(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CampaignDeliveryProgressQuery(new EntityId($id))));
    }

    public function deliveryCancel(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(
            new CancelCampaignDeliveryCommand(new EntityId($id), FormInput::from($request)->integer('version'))
        );
        return new JsonResponse(['status' => 'cancelled']);
    }

    public function deliveryDecision(string $id, string $delivery): ResponseInterface
    {
        $state = $this->queries->execute(new CampaignDeliveryDecisionQuery(new EntityId($id), new EntityId($delivery)));
        if (is_array($state['decision'] ?? null)) {
            $state['decision'] = $this->names->attach([$state['decision']])[0];
        }
        return new JsonResponse($state);
    }

    public function reviewDeliveryDecision(ServerRequest $request, string $id, string $delivery): ResponseInterface
    {
        $f = FormInput::from($request);
        $decision = DeliveryReviewDecision::tryFrom($f->text('decision', 16))
        ?? throw new InvalidArgumentException('Choose a delivery review decision.');
        return new JsonResponse($this->queries->execute(new ReviewCampaignDeliveryDecisionQuery(
            new EntityId($id),
            new EntityId($delivery),
            $decision,
            $f->bodyText('reason'),
            $f->optionalText('evidence', 191)
        )));
    }

    public function confirmDeliveryDecision(ServerRequest $request, string $id, string $delivery): ResponseInterface
    {
        $campaign = new EntityId($id);
        $deliveryId = new EntityId($delivery);
        $this->commands->execute(new ConfirmCampaignDeliveryDecisionCommand(
            $campaign,
            $deliveryId,
            FormInput::from($request)->text('review_token', 65536)
        ));
        return new JsonResponse($this->queries->execute(new CampaignDeliveryDecisionQuery($campaign, $deliveryId)));
    }

    private function channel(FormInput $form): CampaignChannel
    {
        return CampaignChannel::tryFrom($form->optionalText('channel', 5) ?? 'email')
        ?? throw new InvalidArgumentException(\Codefy\Framework\Helpers\trans('Choose email or text delivery.'));
    }
}
