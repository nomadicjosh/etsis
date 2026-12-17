<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Advising\AppointmentTime;
use Domain\Advising\Service\AdvisingAppointmentService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdvisingAppointmentController
{
    public function __construct(
        private AdvisingAppointmentService $service,
        private \Application\Service\AdvisingAppointmentExport $export,
    ) {
    }

    public function staffList(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'staff', 'list');
    }

    public function advisorList(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'advisor', 'list');
    }

    public function ownerList(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'owner', 'list');
    }

    public function staffCalendar(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'staff', 'calendar');
    }

    public function advisorCalendar(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'advisor', 'calendar');
    }

    public function ownerCalendar(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'owner', 'calendar');
    }

    public function myCalendar(#[\SensitiveParameter] ServerRequest $r): ResponseInterface
    {
        $f = FormInput::from($r);
        return new JsonResponse($this->service->calendar(
            'owner',
            null,
            null,
            $f->optionalText('date', 10),
            $f->optionalText('view', 5) ?? 'week',
            $f->boolean('include_cancelled')
        ));
    }

    public function export(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $revision = $form->text('revision', 64);
        return new JsonResponse(['revision' => $revision, 'calendar' => $this->export->prepare(
            $revision,
            $form->optionalText('date', 10),
            $form->optionalText('view', 5) ?? 'week',
            $form->boolean('include_cancelled'),
        )]);
    }

    public function bookingChoices(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        $f = FormInput::from($r);
        return new JsonResponse($this->service->bookingChoices(
            new \Domain\Shared\ValueObject\EntityId($student),
            new \Domain\Shared\ValueObject\EntityId($pursuit),
            $f->optionalId('host_person_id'),
            $f->optionalText('date', 10),
            $f->optionalId('window_id')
        ));
    }

    public function book(#[\SensitiveParameter] ServerRequest $r, string $student, string $pursuit): ResponseInterface
    {
        $f = FormInput::from($r);
        return new JsonResponse($this->service->book(
            new \Domain\Shared\ValueObject\EntityId($student),
            new \Domain\Shared\ValueObject\EntityId($pursuit),
            $f->id('appointment_id'),
            $f->id('window_id'),
            $f->integer('window_version'),
            $f->text('start', 16)
        ));
    }

    public function bookingReceipt(string $student, string $pursuit, string $reference): ResponseInterface
    {
        return new JsonResponse($this->service->bookingReceipt(
            new \Domain\Shared\ValueObject\EntityId($student),
            new \Domain\Shared\ValueObject\EntityId($pursuit),
            new \Domain\Shared\ValueObject\EntityId($reference),
        ));
    }

    public function ownerReceipt(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $appointment,
        string $reference,
    ): ResponseInterface {
        return $this->actionReceipt($request, $student, $pursuit, $appointment, $reference, 'owner');
    }

    public function advisorReceipt(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $appointment,
        string $reference,
    ): ResponseInterface {
        return $this->actionReceipt($request, $student, $pursuit, $appointment, $reference, 'advisor');
    }

    public function staffReceipt(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $appointment,
        string $reference,
    ): ResponseInterface {
        return $this->actionReceipt($request, $student, $pursuit, $appointment, $reference, 'staff');
    }

    private function actionReceipt(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $appointment,
        string $reference,
        string $channel,
    ): ResponseInterface {
        $submission = null;
        if ($request->getMethod() === 'POST') {
            $form = FormInput::from($request);
            $action = $form->optionalText('action', 16) ?? 'schedule';
            $id = $form->id('appointment_id');
            $submission = [
                'appointment_id' => $id->value,
                'operation_id' => $action === 'schedule' ? $id->value : $form->id('operation_id')->value,
                'action' => $action,
                'version' => $action === 'schedule' ? -1 : $form->integer('version'),
                'message' => $form->bodyText('message'),
                'host_person_id' => $action === 'schedule' ? $form->id('host_person_id')->value : null,
                'time' => in_array($action, ['schedule', 'reschedule'], true) ? [
                    'start' => $form->text('start', 16),
                    'end' => $form->text('end', 16),
                    'timezone' => $form->text('timezone', 80),
                ] : null,
            ];
        }
        return new JsonResponse($this->service->actionReceipt(
            new EntityId($student),
            new EntityId($pursuit),
            $channel,
            new EntityId($appointment),
            new EntityId($reference),
            $submission,
            compare: $submission === null && ($request->getQueryParams()['compare'] ?? null) === '1',
        ));
    }

    public function staffSchedule(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'staff', 'schedule');
    }

    public function advisorSchedule(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'advisor', 'schedule');
    }

    public function staffAct(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'staff', 'act');
    }

    public function advisorAct(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'advisor', 'act');
    }

    public function ownerAct(
        #[\SensitiveParameter] ServerRequest $r,
        string $student,
        string $pursuit,
    ): ResponseInterface {
        return $this->dispatch($r, $student, $pursuit, 'owner', 'act');
    }

    private function dispatch(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $channel,
        string $method,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $s = new \Domain\Shared\ValueObject\EntityId($student);
        $p = new \Domain\Shared\ValueObject\EntityId($pursuit);
        if ($method === 'list') {
            return new JsonResponse($this->service->listing(
                $s,
                $p,
                $channel,
                $f->boolean('finished'),
                $f->optionalId('after'),
                $f->optionalId('appointment_id'),
            ));
        }
        if ($method === 'calendar') {
            return new JsonResponse($this->service->calendar(
                $channel,
                $s,
                $p,
                $f->optionalText('date', 10),
                $f->optionalText('view', 5) ?? 'week',
                $f->boolean('include_cancelled')
            ));
        }
        if ($method === 'schedule') {
            return new JsonResponse($this->service->schedule(
                $s,
                $p,
                $channel,
                $f->id('appointment_id'),
                $f->id('host_person_id'),
                $f->text('start', 16),
                $f->text('end', 16),
                $f->text('timezone', 80),
                $f->bodyText('message')
            ));
        }
        $action = $f->text('action', 16);
        $time = $action === 'reschedule' ? new AppointmentTime(
            $f->text('start', 16),
            $f->text('end', 16),
            $f->text('timezone', 80)
        ) : null;
        return new JsonResponse($this->service->act(
            $s,
            $p,
            $channel,
            $f->id('appointment_id'),
            $f->id('operation_id'),
            $action,
            $f->integer('version'),
            $time,
            $f->bodyText('message')
        ));
    }
}
