<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\PublishWaitlistOfferWindowsCommand;
use Domain\Registration\Query\WaitlistOfferWindowsHistoryQuery;
use Domain\Registration\Query\WaitlistOfferWindowsPublicationQuery;
use Domain\Registration\Query\WaitlistOfferWindowsQuery;
use Domain\Registration\Query\WaitlistOfferWindowsReceiptQuery;
use Domain\Registration\Query\WaitlistOfferWindowsReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

/** A term's waitlist seat offer windows: review, publish then read back, receipts and history. */
final readonly class SisWaitlistOfferWindowController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WaitlistOfferWindowsQuery(new EntityId($id))));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $steps = [];
        try {
            foreach ($f->items("steps", 5) as $index => $item) {
                $step = ["offer_hours" => $item->integer("offer_hours", 1, 336)];
                if ($index > 0) {
                    $step["starts_at"] = $item->instant("starts_at")
                        ->setTimezone(new \DateTimeZone("UTC"))->format('Y-m-d\TH:i:s\Z');
                } elseif ($item->has("starts_at")) {
                    throw new \InvalidArgumentException();
                }
                $steps[] = $step;
            }
        } catch (\InvalidArgumentException) {
            throw new ValidationException([[
                "field" => "steps",
                "message" => trans(
                    'Use one through five steps of 1 to 336 hours. The first applies from the start; '
                    . 'each later step needs a start time.'
                ),
            ]]);
        }
        return new JsonResponse($this->queries->execute(new WaitlistOfferWindowsReviewQuery(
            new EntityId($id),
            $steps,
            $f->integer("version", 0, 999),
            $f->text("reason", 1000),
        )));
    }

    public function publish(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $term = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 32768);
        $this->commands->execute(new PublishWaitlistOfferWindowsCommand($term, $token));
        return new JsonResponse($this->queries->execute(new WaitlistOfferWindowsPublicationQuery($term, $token)));
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new WaitlistOfferWindowsReceiptQuery(
            new EntityId($id),
            $input->id("publication_id"),
            $input->optionalBoolean("compare") ?? false,
        )));
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new WaitlistOfferWindowsHistoryQuery(
            new EntityId($id),
            FormInput::from($request)->optionalText("cursor", 8192),
        )));
    }
}
