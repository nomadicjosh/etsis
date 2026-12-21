<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Query\ContactChangeReceiptQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ContactChangeReceiptController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function mine(ServerRequest $request): ResponseInterface
    {
        return $this->read($request, null);
    }

    public function staff(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->read($request, new EntityId($id));
    }

    private function read(ServerRequest $request, ?EntityId $person): ResponseInterface
    {
        $form = FormInput::from($request);
        $data = $request->getParsedBody();
        if ($form->has('submission') && !is_array($data['submission'])) {
            throw new InvalidArgumentException('Supply the original contact submission.');
        }
        $receipt = $this->queries->execute(new ContactChangeReceiptQuery(
            $person ?? $form->id('person_id'),
            $person !== null,
            $form->text('area', 20),
            $form->integer('version', 1, ContactChangeReceiptQuery::MAX_VERSION),
            $data['submission'] ?? null,
        ));
        return new JsonResponse(['receipt' => $receipt]);
    }
}
