<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\PublishGraduatePolicyCommand;
use Domain\Registration\Query\GraduatePolicyLevelsQuery;
use Domain\Registration\Query\GraduatePolicyPublicationQuery;
use Domain\Registration\Query\GraduatePolicyQuery;
use Domain\Registration\Query\GraduatePolicyReceiptQuery;
use Domain\Registration\Query\GraduatePolicyReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisGraduatePolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function receipt(ServerRequest $request): ResponseInterface
    {
        $id = FormInput::from($request)->id('publication_id');
        return new JsonResponse(['receipt' => $this->queries->execute(new GraduatePolicyReceiptQuery($id))], 200, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function view(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GraduatePolicyQuery()));
    }
    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new GraduatePolicyReviewQuery(
                $this->rules($request),
                $f->integer("version"),
                $f->bodyText("reason"),
            )),
        );
    }
    public function publish(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $publication = $f->id("publication_id");
        $rules = $this->rules($request);
        $version = $f->integer("version");
        $reason = $f->bodyText("reason");
        $token = $f->text("review_token", 8192);
        $this->commands->execute(new PublishGraduatePolicyCommand($publication, $rules, $version, $reason, $token));
        return new JsonResponse($this->queries->execute(
            new GraduatePolicyPublicationQuery($publication, $rules, $version, $reason, $token),
        ));
    }
    public function levels(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new GraduatePolicyLevelsQuery($f->search(maximum: 80), $f->optionalId("after"))),
        );
    }
    private function rules(ServerRequest $request): array
    {
        $data = $request->getParsedBody();
        $rules = is_array($data) ? $data["rules"] ?? null : null;
        if (!is_array($rules)) {
            throw new ValidationException([
                [
                    "field" => "rules",
                    "message" => trans("Provide institutional graduate-course registration rules."),
                ],
            ]);
        }
        return $rules;
    }
}
