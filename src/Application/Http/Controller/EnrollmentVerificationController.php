<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Query\EnrollmentVerificationQuery;
use Domain\Student\Query\EnrollmentVerificationSettingsQuery;
use Domain\Student\Query\EnrollmentVerificationTermsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** The signed-in student's own enrollment verification letters. Responses are private and never cached. */
final readonly class EnrollmentVerificationController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function settings(): ResponseInterface
    {
        return $this->respond($this->queries->execute(new EnrollmentVerificationSettingsQuery()));
    }

    public function terms(ServerRequest $request, string $student): ResponseInterface
    {
        $form = FormInput::from($request);
        return $this->respond($this->queries->execute(new EnrollmentVerificationTermsQuery(
            new EntityId($student),
            $form->search('search', 80),
            $form->optionalId('after'),
        )));
    }

    public function letter(ServerRequest $request, string $student): ResponseInterface
    {
        return $this->respond($this->queries->execute(new EnrollmentVerificationQuery(
            new EntityId($student),
            FormInput::from($request)->id('term_id'),
        )));
    }

    private function respond(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }
}
