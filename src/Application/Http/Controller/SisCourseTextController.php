<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\SaveCourseTextCommand;
use Domain\Catalog\Query\CatalogRecordQuery;
use Domain\Catalog\ValueObject\CourseText;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisCourseTextController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CatalogRecordQuery("courses", new EntityId($id))));
    }

    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists('course_number', $body)) {
            throw new ValidationException([['field' => 'course_number',
                'message' => trans('Provide the course number, or explicitly leave it blank.')]]);
        }
        $this->commands->execute(
            new SaveCourseTextCommand(new EntityId($id), CourseText::fromArray($body), $f->text("revision", 64)),
        );
        return new JsonResponse(["status" => "saved"]);
    }
}
