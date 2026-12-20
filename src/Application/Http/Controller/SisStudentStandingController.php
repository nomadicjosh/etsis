<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\RecordStudentStandingCommand;
use Domain\Student\Command\SaveStandingDefinitionCommand;
use Domain\Student\Query\OwnStandingDecisionQuery;
use Domain\Student\Query\SavedStandingDefinitionQuery;
use Domain\Student\Query\StandingDecisionReceiptQuery;
use Domain\Student\Query\StandingDefinitionQuery;
use Domain\Student\Query\StandingDefinitionsQuery;
use Domain\Student\Query\StandingProposalQuery;
use Domain\Student\Query\StandingProposalTermsQuery;
use Domain\Student\Query\StandingTimelineQuery;
use Domain\Student\Query\StudentStandingDecisionQuery;
use Domain\Student\Query\StudentStandingQuery;
use Domain\Student\Query\StudentStandingReadQuery;
use Domain\Student\Query\StudentStandingReviewQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisStudentStandingController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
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
            $this->queries->execute(
                new StandingDefinitionsQuery($f->search("search", 80), $f->optionalId("after"), $setup),
            ),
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
        $id = $f->optionalId("id");
        $code = $f->text("code", 32);
        $title = $f->text("title", 120);
        $active = $f->requiredBoolean("active");
        $version = $f->optionalInteger("version");
        $this->commands->execute(
            new SaveStandingDefinitionCommand($id, $code, $title, $active, $version, $operation),
        );
        return new JsonResponse([
            'operation_id' => $operation->value,
            'definition' => $this->queries->execute(
                new SavedStandingDefinitionQuery($id, $code, $title, $active, $version, $operation),
            ),
        ]);
    }

    public function definition(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StandingDefinitionQuery(new EntityId($id))));
    }

    public function view(string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new StudentStandingQuery(new EntityId($student), new EntityId($pursuit))),
        );
    }

    public function review(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $f = $this->input($request);
        return new JsonResponse(
            $this->queries->execute(new StudentStandingReviewQuery(
                new EntityId($student),
                new EntityId($pursuit),
                $f->values("rows", 50),
                $f->text("revision", 64),
                $f->bodyText("reason"),
                $f->boolean("historical_evidence"),
                $this->proposal($request),
            )),
        );
    }

    public function commit(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $f = $this->input($request);
        $arguments = [
            new EntityId($student),
            new EntityId($pursuit),
            $f->id("operation_id"),
            $f->values("rows", 50),
            $f->text("revision", 64),
            $f->bodyText("reason"),
            $f->bodyText("review_token"),
            $f->boolean("historical_evidence"),
            $this->proposal($request),
        ];
        $this->commands->execute(new RecordStudentStandingCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new StudentStandingDecisionQuery(...$arguments)));
    }

    public function owner(string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new StudentStandingReadQuery(new EntityId($student), new EntityId($pursuit), false),
            ),
        );
    }

    public function ownerDecision(string $student, string $pursuit, string $reference): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OwnStandingDecisionQuery(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($reference),
        )));
    }

    public function advisor(string $student, string $pursuit): ResponseInterface
    {
        $s = new EntityId($student);
        $p = new EntityId($pursuit);
        $result = $this->queries->execute(new StudentStandingReadQuery($s, $p, true));
        return new JsonResponse(['student_id' => $s->value, 'pursuit_id' => $p->value] + $result);
    }

    public function decisionReceipt(string $student, string $pursuit, string $reference): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StandingDecisionReceiptQuery(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($reference),
        )));
    }

    public function timeline(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new StandingTimelineQuery(
                new EntityId($student),
                new EntityId($pursuit),
                FormInput::from($request)->optionalText("cursor", 8192),
            )),
        );
    }

    public function proposalTerms(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new StandingProposalTermsQuery(
            new EntityId($student),
            new EntityId($pursuit),
            $input->search('search', 80),
            $input->optionalId('after'),
        )));
    }

    public function propose(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new StandingProposalQuery(
            new EntityId($student),
            new EntityId($pursuit),
            $input->optionalId('term_id'),
            $input->optionalId('load_id'),
        )));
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
                        trans("Provide the standing periods, including an explicit empty list to clear them."),
                ],
            ]);
        }
        return FormInput::from($request);
    }
}
