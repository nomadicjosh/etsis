<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Advising\Service\AdvisingCheckInService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdvisingCheckInController
{
    public function __construct(private AdvisingCheckInService $service)
    {
    }
    public function staffList(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($request, $student, $pursuit, "staff", "list");
    }
    public function staffRecord(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($request, $student, $pursuit, "staff", "record");
    }
    public function staffAct(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($request, $student, $pursuit, "staff", "act");
    }
    public function advisorList(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($request, $student, $pursuit, "advisor", "list");
    }
    public function advisorRecord(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($request, $student, $pursuit, "advisor", "record");
    }
    public function advisorAct(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($request, $student, $pursuit, "advisor", "act");
    }
    public function ownerList(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($request, $student, $pursuit, "owner", "list");
    }
    public function ownerAct(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($request, $student, $pursuit, "owner", "act");
    }
    public function ownerReceipt(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $checkin,
        string $action,
    ): ResponseInterface {
        return $this->receipt($request, $student, $pursuit, $checkin, $action, 'owner');
    }

    public function staffReceipt(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $checkin,
        string $action,
    ): ResponseInterface {
        return $this->receipt($request, $student, $pursuit, $checkin, $action, 'staff');
    }

    public function advisorReceipt(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $checkin,
        string $action,
    ): ResponseInterface {
        return $this->receipt($request, $student, $pursuit, $checkin, $action, 'advisor');
    }

    private function receipt(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $checkin,
        string $action,
        string $channel,
    ): ResponseInterface {
        $submission = null;
        if ($request->getMethod() === 'POST') {
            $form = FormInput::from($request);
            $submission = $action === 'record' ? [
                'held_on' => $form->text('held_on', 10),
                'due_on' => $this->dueOn($request),
                'private_note' => $this->privateNote($request),
                'next_step' => $form->bodyText('next_step'),
            ] : ['version' => $form->integer('version'), 'message' => $form->bodyText('message')];
        }
        return new JsonResponse($this->service->receipt(
            new EntityId($student),
            new EntityId($pursuit),
            $channel,
            new EntityId($checkin),
            $action,
            $submission,
            compare: $submission === null && ($request->getQueryParams()['compare'] ?? null) === '1',
        ));
    }

    private function dueOn(#[\SensitiveParameter] ServerRequest $request): ?string
    {
        $body = $request->getParsedBody();
        if (
            !array_key_exists("due_on", $body) ||
            ($body["due_on"] !== null && !is_string($body["due_on"]))
        ) {
            throw new \InvalidArgumentException(
                "Provide a follow-up date or explicitly choose none.",
            );
        }
        return $body["due_on"];
    }

    private function privateNote(#[\SensitiveParameter] ServerRequest $request): string
    {
        $note = $request->getParsedBody()["private_note"] ?? "";
        if (!is_string($note) || strlen($note) > 4000) {
            throw new \InvalidArgumentException("Provide a bounded private note.");
        }
        return $note;
    }

    private function dispatch(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $channel,
        string $action,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $s = new EntityId($student);
        $p = new EntityId($pursuit);
        return new JsonResponse(
            match ($action) {
                "list" => $this->service->listing(
                    $s,
                    $p,
                    $channel,
                    $f->boolean("finished"),
                    $f->optionalId("after"),
                    $f->optionalId('checkin_id'),
                ),
                "record" => $this->service->record(
                    $s,
                    $p,
                    $channel,
                    $f->id("checkin_id"),
                    $f->text("held_on", 10),
                    $this->dueOn($request),
                    $f->bodyText("next_step"),
                    $this->privateNote($request),
                ),
                "act" => $this->service->act(
                    $s,
                    $p,
                    $channel,
                    $f->id("checkin_id"),
                    $f->text("action", 12),
                    $f->integer("version"),
                    $f->bodyText("message"),
                ),
            },
        );
    }
}
