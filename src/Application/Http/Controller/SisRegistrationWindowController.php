<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\PublishRegistrationWindowCommand;
use Domain\Registration\Query\RegistrationWindowHistoryQuery;
use Domain\Registration\Query\RegistrationWindowPublicationQuery;
use Domain\Registration\Query\RegistrationWindowQuery;
use Domain\Registration\Query\RegistrationWindowReceiptQuery;
use Domain\Registration\Query\RegistrationWindowReviewQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisRegistrationWindowController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RegistrationWindowQuery(new EntityId($id))));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $opens = $f->instant("opens_at");
        $closes = $f->instant("closes_at");
        if ($closes < $opens) {
            throw new ValidationException([
                ["field" => "closes_at", "message" => trans("Registration must close on or after it opens.")],
            ]);
        }
        return new JsonResponse($this->queries->execute(new RegistrationWindowReviewQuery(
            new EntityId($id),
            $opens,
            $closes,
            $f->integer("course_limit", 1, 1000),
            $f->integer("version", 0, 999),
            $f->text("reason", 1000),
        )));
    }

    public function publish(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $term = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 32768);
        $this->commands->execute(new PublishRegistrationWindowCommand($term, $token));
        return new JsonResponse($this->queries->execute(new RegistrationWindowPublicationQuery($term, $token)));
    }

    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RegistrationWindowReceiptQuery(
            new EntityId($id),
            $input->id('publication_id'),
            $input->optionalBoolean('compare') ?? false,
        )));
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RegistrationWindowHistoryQuery(
            new EntityId($id),
            FormInput::from($request)->optionalText("cursor", 8192),
        )));
    }
}
