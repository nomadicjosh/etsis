<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Import\Command\CancelImportJobCommand;
use Domain\Import\Command\DeleteImportNoticeCommand;
use Domain\Import\Command\ReadImportNoticeCommand;
use Domain\Import\Query\ImportJobsQuery;
use Domain\Import\Query\ImportJobStatusQuery;
use Domain\Import\Query\ImportNoticesQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisImportQueueController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }
    public function page(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ImportJobsQuery($this->after($request))));
    }
    public function status(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ImportJobStatusQuery(new EntityId($id))));
    }
    public function cancel(string $id): ResponseInterface
    {
        $job = new EntityId($id);
        $this->commands->execute(new CancelImportJobCommand($job));
        return new JsonResponse($this->queries->execute(new ImportJobStatusQuery($job)));
    }
    public function notices(ServerRequest $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        return new JsonResponse(
            $this->queries->execute(new ImportNoticesQuery(
                ($query["scope"] ?? "") !== "all",
                $this->after($request),
            )),
        );
    }
    public function read(ServerRequest $request): ResponseInterface
    {
        $this->commands->execute(new ReadImportNoticeCommand(
            new EntityId(FormInput::from($request)->text("id", 26)),
        ));
        return new JsonResponse(["saved" => true]);
    }
    public function remove(ServerRequest $request): ResponseInterface
    {
        $this->commands->execute(new DeleteImportNoticeCommand(
            new EntityId(FormInput::from($request)->text("id", 26)),
        ));
        return new JsonResponse(["removed" => true]);
    }
    private function after(ServerRequest $request): ?EntityId
    {
        $after = $request->getQueryParams()["after"] ?? null;
        if ($after !== null && !is_string($after)) {
            throw new \InvalidArgumentException(\Codefy\Framework\Helpers\trans('Choose a valid import page.'));
        }
        return $after === null ? null : new EntityId($after);
    }
}
