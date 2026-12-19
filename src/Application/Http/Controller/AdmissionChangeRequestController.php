<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\FinishAdmissionChangeRequestCommand;
use Domain\Admissions\Command\RequestAdmissionChangeCommand;
use Domain\Admissions\Query\AdmissionChangeRequestOutcomeQuery;
use Domain\Admissions\Query\AdmissionChangeRequestReceiptsQuery;
use Domain\Admissions\Query\AdmissionChangeRequestsQuery;
use Domain\Admissions\Query\AdmissionChangeRequestThreadQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionChangeRequestController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function mine(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->listing($request, $id, true);
    }

    public function staff(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->listing($request, $id, false);
    }

    public function thread(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->readThread($request, $id, false);
    }

    public function threadMine(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->readThread($request, $id, true);
    }

    public function receipts(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->lookup($request, $id, false);
    }

    public function receiptsMine(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->lookup($request, $id, true);
    }

    /** Opens the request under the applicant's own identifier, then reads back its accepted result. */
    public function request(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $application = new EntityId($id);
        $requestId = $f->id('request_id');
        $area = $f->text('area', 20);
        $message = $f->text('message', 1000);
        $revision = $f->integer('application_revision');
        $this->commands->execute(
            new RequestAdmissionChangeCommand($application, $requestId, $area, $message, $revision),
        );
        return new JsonResponse($this->queries->execute(new AdmissionChangeRequestOutcomeQuery(
            $application,
            $requestId,
            true,
            'request',
            0,
            $revision,
            $message,
            $area,
        )));
    }

    public function cancel(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->finish($request, $id, true);
    }

    public function close(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->finish($request, $id, false);
    }

    private function listing(ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new AdmissionChangeRequestsQuery(
            new EntityId($id),
            $mine,
            $f->boolean('finished'),
            $f->optionalId('after'),
            $f->boolean('replies_only'),
        )));
    }

    private function readThread(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        bool $mine,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new AdmissionChangeRequestThreadQuery(
            new EntityId($id),
            FormInput::from($request)->id('request_id'),
            $mine,
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    private function lookup(#[\SensitiveParameter] ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $input = FormInput::from($request);
        $expected = null;
        if ($input->has('action')) {
            $expected = [
                'action' => $input->text('action', 10),
                'area' => $input->optionalText('area', 20),
                'message' => $input->text('message', 1000),
                'application_revision' => $input->integer('application_revision'),
                'version' => $input->optionalInteger('version'),
            ];
        }
        return new JsonResponse($this->queries->execute(new AdmissionChangeRequestReceiptsQuery(
            new EntityId($id),
            $input->id('request_id'),
            $mine,
            $expected,
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    /** Cancels (applicant) or closes (staff) the request, then reads back its accepted result. */
    private function finish(ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $f = FormInput::from($request);
        $application = new EntityId($id);
        $requestId = $f->id('request_id');
        $version = $f->integer('version');
        $revision = $f->integer('application_revision');
        $message = $f->text('message', 1000);
        $this->commands->execute(
            new FinishAdmissionChangeRequestCommand($application, $requestId, $mine, $version, $revision, $message),
        );
        return new JsonResponse($this->queries->execute(new AdmissionChangeRequestOutcomeQuery(
            $application,
            $requestId,
            $mine,
            $mine ? 'cancel' : 'close',
            $version,
            $revision,
            $message,
        )));
    }
}
