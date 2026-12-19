<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\SaveCourseAuditingPolicyCommand;
use Domain\Registration\Query\CourseAuditingPolicyQuery;
use Domain\Registration\ValueObject\CourseAuditing;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class CourseAuditingPolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function current(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseAuditingPolicyQuery(new EntityId($id))));
    }

    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        $policy = $form->boolean('allowed') ? new CourseAuditing(
            $form->integer('fee_minor', 0, \Domain\Finance\ValueObject\Money::MAX_MINOR),
            $form->boolean('self_service'),
        ) : null;
        $this->commands->execute(
            new SaveCourseAuditingPolicyCommand(new EntityId($id), $policy, $form->text('revision', 64)),
        );
        return $this->current($id);
    }
}
