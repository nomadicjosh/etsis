<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\StudentStandingService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisStudentStandingController
{
    public function __construct(private StudentStandingService $service)
    {
    }

    public function definitions(ServerRequest $request): ResponseInterface
    {
        return $this->page($request, true);
    }

    public function choices(ServerRequest $request): ResponseInterface
    {
        return $this->page($request, false);
    }

    private function page(ServerRequest $request, bool $setup): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->definitions($f->search("search", 80), $f->optionalId("after"), $setup),
        );
    }

    public function save(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        if (!$f->has('id') || !$f->has('version')) {
            throw new \Domain\Shared\Exception\ValidationException([
                ['field' => 'version',
                    'message' => trans('Provide the standing definition identity and version explicitly.')],
            ]);
        }
        return new JsonResponse([
            'operation_id' => $operation->value,
            'definition' => $this->service->saveDefinition(
                $f->optionalId("id"),
                $f->text("code", 32),
                $f->text("title", 120),
                $f->requiredBoolean("active"),
                $f->optionalInteger("version"),
                $operation,
            ),
        ]);
    }

    public function definition(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->definition(new EntityId($id)));
    }

    public function view(string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse($this->service->view(new EntityId($student), new EntityId($pursuit)));
    }

    public function review(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $f = $this->input($request);
        return new JsonResponse(
            $this->service->review(
                new EntityId($student),
                new EntityId($pursuit),
                $f->values("rows", 50),
                $f->text("revision", 64),
                $f->bodyText("reason"),
                $f->boolean("historical_evidence"),
                $this->proposal($request),
            ),
        );
    }

    public function commit(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $f = $this->input($request);
        return new JsonResponse(
            $this->service->commit(
                new EntityId($student),
                new EntityId($pursuit),
                $f->id("operation_id"),
                $f->values("rows", 50),
                $f->text("revision", 64),
                $f->bodyText("reason"),
                $f->bodyText("review_token"),
                $f->boolean("historical_evidence"),
                $this->proposal($request),
            ),
        );
    }

    public function owner(string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse($this->service->read(new EntityId($student), new EntityId($pursuit)));
    }

    public function ownerDecision(string $student, string $pursuit, string $reference): ResponseInterface
    {
        return new JsonResponse($this->service->ownerDecision(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($reference),
        ));
    }

    public function advisor(string $student, string $pursuit): ResponseInterface
    {
        $s = new EntityId($student);
        $p = new EntityId($pursuit);
        $result = $this->service->read($s, $p, advisor: true);
        return new JsonResponse(['student_id' => $s->value, 'pursuit_id' => $p->value] + $result);
    }

    public function decisionReceipt(string $student, string $pursuit, string $reference): ResponseInterface
    {
        return new JsonResponse($this->service->decisionReceipt(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($reference),
        ));
    }

    public function timeline(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse(
            $this->service->timeline(
                new EntityId($student),
                new EntityId($pursuit),
                FormInput::from($request)->optionalText("cursor", 8192),
            ),
        );
    }

    public function proposalTerms(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->service->proposalTerms(
            new EntityId($student),
            new EntityId($pursuit),
            $input->search('search', 80),
            $input->optionalId('after')
        ));
    }

    public function propose(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit
    ): ResponseInterface {
        return new JsonResponse($this->service->propose(
            new EntityId($student),
            new EntityId($pursuit),
            FormInput::from($request)->optionalId('term_id'),
            FormInput::from($request)->optionalId('load_id')
        ));
    }

    private function proposal(#[\SensitiveParameter] ServerRequest $request): ?array
    {
        $body = $request->getParsedBody();
        $proposal = $body['proposal'] ?? null;
        if ($proposal !== null && !is_array($proposal)) {
            throw new \InvalidArgumentException(\Codefy\Framework\Helpers\trans_html('Use a valid standing proposal.'));
        }
        return $proposal;
    }

    private function input(#[\SensitiveParameter] ServerRequest $request): FormInput
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists("rows", $body)) {
            throw new \Domain\Shared\Exception\ValidationException([
                [
                    "field" => "rows",
                    "message" =>
                        "Provide the standing periods, including an explicit empty list to clear them.",
                ],
            ]);
        }
        return FormInput::from($request);
    }
}
