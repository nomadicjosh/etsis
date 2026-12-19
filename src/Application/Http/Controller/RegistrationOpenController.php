<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\DeleteRegistrationOpenNoticeCommand;
use Domain\Registration\Command\MarkRegistrationOpenNoticeReadCommand;
use Domain\Registration\Query\RegistrationOpenNoticesQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class RegistrationOpenController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $input = new FormInput($request->getQueryParams());
        $include = $input->search('include_read', 1);
        if (!in_array($include, ['', '0', '1'], true)) {
            throw new InvalidArgumentException(trans('Choose whether to include read registration notices.'));
        }
        return new JsonResponse($this->queries->execute(new RegistrationOpenNoticesQuery(
            $include !== '1',
            $input->optionalText('after_at', 27),
            $input->optionalId('after'),
        )));
    }

    /** The notice is read for this revision once the command completes. */
    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new MarkRegistrationOpenNoticeReadCommand(
            new EntityId($id),
            FormInput::from($request)->integer('revision', 1, 1000),
        ));
        return new JsonResponse(['unread' => false]);
    }

    /** The notice is deleted for this revision once the command completes. */
    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new DeleteRegistrationOpenNoticeCommand(
            new EntityId($id),
            FormInput::from($request)->integer('revision', 1, 1000),
        ));
        return new JsonResponse(['deleted' => true]);
    }
}
