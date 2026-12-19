<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\AmendSectionOfferingCommand;
use Domain\Registration\Command\PublishSectionCommand;
use Domain\Registration\Command\SelectSectionVersionCommand;
use Domain\Registration\Query\SectionAmendmentReceiptQuery;
use Domain\Registration\Query\SectionAmendmentReviewQuery;
use Domain\Registration\Query\SectionPublicationReceiptQuery;
use Domain\Registration\Query\SectionPublicationReviewQuery;
use Domain\Registration\Query\SectionPublicationSetupQuery;
use Domain\Registration\Query\SectionSelectionHistoryQuery;
use Domain\Registration\Query\SectionVersionSelectionReceiptQuery;
use Domain\Registration\Query\SectionVersionSelectionReviewQuery;
use Domain\Registration\Query\SectionVersionsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisSectionPublicationController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function setup(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SectionPublicationSetupQuery(new EntityId($id))));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new SectionPublicationReviewQuery(
                    new EntityId($id),
                    $f->text("instruction_starts_on", 10),
                    $f->text("instruction_ends_on", 10),
                    $f->bodyText("reason"),
                    $f->boolean("create_in_moodle"),
                ),
            ),
        );
    }

    public function publish(ServerRequest $request, string $id): ResponseInterface
    {
        $section = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 65536);
        $this->commands->execute(new PublishSectionCommand($section, $token));
        return new JsonResponse($this->queries->execute(new SectionPublicationReceiptQuery($section, $token)));
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new SectionVersionsQuery(
                    new EntityId($id),
                    FormInput::from($request)->optionalText("cursor", 16384),
                ),
            ),
        );
    }

    public function selectionReview(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new SectionVersionSelectionReviewQuery(new EntityId($id), $f->id("version_id"), $f->bodyText("reason")),
            ),
        );
    }

    public function select(ServerRequest $request, string $id): ResponseInterface
    {
        $section = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 32768);
        $this->commands->execute(new SelectSectionVersionCommand($section, $token));
        return new JsonResponse($this->queries->execute(new SectionVersionSelectionReceiptQuery($section, $token)));
    }

    public function amendmentReview(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new SectionAmendmentReviewQuery(new EntityId($id), $f->id("version_id"), $f->bodyText("reason")),
            ),
        );
    }

    public function amend(ServerRequest $request, string $id): ResponseInterface
    {
        $section = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 32768);
        $this->commands->execute(new AmendSectionOfferingCommand($section, $token));
        return new JsonResponse($this->queries->execute(new SectionAmendmentReceiptQuery($section, $token)));
    }

    public function selectionHistory(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new SectionSelectionHistoryQuery(
                    new EntityId($id),
                    FormInput::from($request)->optionalText("cursor", 16384),
                ),
            ),
        );
    }
}
