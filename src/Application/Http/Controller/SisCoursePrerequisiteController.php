<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\SaveCoursePrerequisitesCommand;
use Domain\Catalog\Query\CoursePrerequisitesQuery;
use Domain\Catalog\Query\PrerequisiteLabelsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisCoursePrerequisiteController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function current(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CoursePrerequisitesQuery(new EntityId($id))));
    }

    public function save(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists('groups', $body)) {
            throw new InvalidArgumentException(trans(
                'Provide all prerequisite choices, including an empty list to clear them.'
            ));
        }
        if (array_key_exists('corequisites', $body) && !is_array($body['corequisites'])) {
            throw new InvalidArgumentException(trans('Provide a co-requisite course list.'));
        }
        if (isset($body['rule']) && !is_array($body['rule'])) {
            throw new InvalidArgumentException(trans('Provide a nested prerequisite rule or clear it explicitly.'));
        }
        if (
            !array_key_exists('credit_origin', $body)
            || ($body['credit_origin'] !== null && !is_string($body['credit_origin']))
        ) {
            throw new InvalidArgumentException(trans(
                'Provide prerequisite coursework origin or explicitly use the default.'
            ));
        }
        $f = FormInput::from($request);
        if (
            !array_key_exists('requirement_credit_origins', $body)
            || ($body['requirement_credit_origins'] !== null && !is_array($body['requirement_credit_origins']))
        ) {
            throw new InvalidArgumentException(trans(
                'Provide requirement coursework sources or explicitly inherit all.'
            ));
        }
        if (
            !array_key_exists('completion_windows', $body)
            || ($body['completion_windows'] !== null && !is_array($body['completion_windows']))
        ) {
            throw new InvalidArgumentException(trans(
                'Provide completion windows or explicitly leave all requirements unrestricted.'
            ));
        }
        if (
            !array_key_exists('equivalents', $body)
            || ($body['equivalents'] !== null && !is_array($body['equivalents']))
        ) {
            throw new InvalidArgumentException(trans(
                'Provide prerequisite equivalents or explicitly choose none.'
            ));
        }
        $course = new EntityId($id);
        $this->commands->execute(new SaveCoursePrerequisitesCommand(
            $course,
            $f->values('groups', 100),
            $f->text('revision', 64),
            array_key_exists('minimums', $body) ? $f->values('minimums', 100) : null,
            array_key_exists('grade_points_milli', $body) ? $f->values('grade_points_milli', 100) : null,
            array_key_exists('corequisites', $body) ? $f->values('corequisites', 20) : null,
            $f->optionalInteger('minimum_requirements'),
            $body['rule'] ?? null,
            $body['credit_origin'],
            $body['requirement_credit_origins'],
            $body['completion_windows'],
            $body['equivalents'],
        ));
        return new JsonResponse($this->queries->execute(new CoursePrerequisitesQuery($course)));
    }

    public function labels(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new PrerequisiteLabelsQuery(FormInput::from($request)->values('ids', 100))),
        );
    }
}
