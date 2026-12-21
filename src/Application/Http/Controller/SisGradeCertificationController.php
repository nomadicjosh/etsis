<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Gradebook\Command\CertifyClassGradesCommand;
use Domain\Gradebook\Query\GradeCertificationConfirmationQuery;
use Domain\Gradebook\Query\GradeCertificationQuery;
use Domain\Gradebook\Query\GradeCertificationReadinessQuery;
use Domain\Gradebook\Query\GradeCertificationReceiptQuery;
use Domain\Gradebook\Query\GradeCertificationReviewQuery;
use Domain\Gradebook\Query\GradeCertificationsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisGradeCertificationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function readiness(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradeCertificationReadinessQuery(new EntityId($id))));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new GradeCertificationReviewQuery(
                new EntityId($id),
                $f->text("reason", 1000),
                $f->boolean("acknowledged_history_gaps"),
            )),
        );
    }

    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [
            new EntityId($id),
            $f->id("operation_id"),
            $f->text("revision", 64),
            $f->integer("expected_version", 0),
            $f->text("reason", 1000),
            $f->boolean("acknowledged_history_gaps"),
            $f->text("review_token", 8192),
        ];
        $this->commands->execute(new CertifyClassGradesCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new GradeCertificationConfirmationQuery(...$arguments)));
    }

    public function decisionReceipt(string $id, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new GradeCertificationReceiptQuery(new EntityId($id), new EntityId($operation)),
        ));
    }

    public function listing(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new GradeCertificationsQuery(
                new EntityId($id),
                new FormInput($request->getQueryParams())->optionalInteger("before") ?? 0,
            )),
        );
    }

    public function detail(string $id, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new GradeCertificationQuery(new EntityId($id), new EntityId($operation)),
        ));
    }
}
