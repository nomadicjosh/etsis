<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Gradebook\Command\PublishGradeComparisonPolicyCommand;
use Domain\Gradebook\Query\GradeComparisonPolicyPublicationQuery;
use Domain\Gradebook\Query\GradeComparisonPolicyQuery;
use Domain\Gradebook\Query\GradeComparisonPolicyReceiptQuery;
use Domain\Gradebook\Query\GradeComparisonPolicyReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisGradeComparisonPolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function view(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradeComparisonPolicyQuery()));
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new GradeComparisonPolicyReviewQuery(
                $this->rules($request),
                $f->integer("version"),
                $f->bodyText("reason"),
            )),
        );
    }

    public function receipt(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new GradeComparisonPolicyReceiptQuery(FormInput::from($request)->id('publication_id')),
        ));
    }

    public function publish(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [
            $f->id("publication_id"),
            $this->rules($request),
            $f->integer("version"),
            $f->bodyText("reason"),
            $f->text("review_token", 8192),
        ];
        $this->commands->execute(new PublishGradeComparisonPolicyCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new GradeComparisonPolicyPublicationQuery(...$arguments)));
    }

    private function rules(ServerRequest $request): array
    {
        $data = $request->getParsedBody();
        $rules = is_array($data) ? $data["rules"] ?? null : null;
        if (!is_array($rules)) {
            throw new ValidationException([
                ["field" => "rules", "message" => trans("Provide institutional grade-comparison rules.")],
            ]);
        }
        return $rules;
    }
}
