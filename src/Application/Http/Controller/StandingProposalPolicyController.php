<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\Exception\ValidationException;
use Domain\Student\Command\PublishStandingProposalPolicyCommand;
use Domain\Student\Query\PublishedStandingProposalPolicyQuery;
use Domain\Student\Query\ReviewStandingProposalPolicyQuery;
use Domain\Student\Query\StandingProposalPolicyQuery;
use Domain\Student\Query\StandingProposalPublicationReceiptQuery;
use Domain\Student\Query\StandingProposalTargetsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class StandingProposalPolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function view(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StandingProposalPolicyQuery()));
    }
    public function review(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ReviewStandingProposalPolicyQuery(
                $this->rules($request),
                $f->integer("version"),
                $f->bodyText("reason"),
            )),
        );
    }
    public function publish(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $publication = $f->id("publication_id");
        $rules = $this->rules($request);
        $version = $f->integer("version");
        $reason = $f->bodyText("reason");
        $token = $f->text("review_token", 8192);
        $this->commands->execute(
            new PublishStandingProposalPolicyCommand($publication, $rules, $version, $reason, $token),
        );
        return new JsonResponse(
            $this->queries->execute(
                new PublishedStandingProposalPolicyQuery($publication, $rules, $version, $reason, $token),
            ),
        );
    }
    public function targets(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new StandingProposalTargetsQuery(
            $f->text('kind', 40),
            $f->optionalText('search', 80) ?? '',
            $f->optionalId('after')
        )));
    }

    public function receipt(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new StandingProposalPublicationReceiptQuery(FormInput::from($request)->id('publication_id')),
        ));
    }

    private function rules(#[\SensitiveParameter] ServerRequest $request): array
    {
        $data = $request->getParsedBody();
        $rules = is_array($data) ? $data["rules"] ?? null : null;
        if (!is_array($rules)) {
            throw new ValidationException([
                [
                    "field" => "rules",
                    "message" => \Codefy\Framework\Helpers\trans_html('Provide institutional standing proposal rules.'),
                ],
            ]);
        }
        return $rules;
    }
}
