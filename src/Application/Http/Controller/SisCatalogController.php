<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Codefy\CommandBus\CommandBus;
use Codefy\Framework\Http\BaseController;
use Domain\Catalog\Command\CreateCatalogProgramCommand;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final class SisCatalogController extends BaseController
{
    public function __construct(private readonly CommandBus $commands)
    {
    }

    public function program(ServerRequest $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        $id = EntityId::generate();
        $code = $this->text($data, "code");
        $this->commands->execute(new CreateCatalogProgramCommand($id, $code, $this->text($data, "title")));
        return new JsonResponse(["id" => $id->value, "code" => $code], 201);
    }

    private function text(mixed $data, string $key): string
    {
        if (!is_array($data) || !isset($data[$key]) || !is_string($data[$key]) || trim($data[$key]) === "") {
            throw new InvalidArgumentException(trans("A required field is missing or invalid."));
        }
        return trim($data[$key]);
    }
}
