<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Person\Service\ContactChangeReceipts;
use Domain\Person\Service\ProfileLedger;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ContactChangeReceiptController
{
    public function __construct(private ContactChangeReceipts $receipts)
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
        $receipt = $this->receipts->find(
            $person ?? $form->id('person_id'),
            $person !== null,
            $form->text('area', 20),
            $form->integer('version', 1, ProfileLedger::MAX_EVENTS),
            $data['submission'] ?? null,
        );
        return new JsonResponse(['receipt' => $receipt]);
    }
}
