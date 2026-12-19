<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\DisableApplicationFormCommand;
use Domain\Admissions\Command\PublishApplicationFormCommand;
use Domain\Admissions\Command\SaveApplicationFormCommand;
use Domain\Admissions\Command\SubmitApplicationCommand;
use Domain\Admissions\Query\ActiveApplicationFormQuery;
use Domain\Admissions\Query\ApplicationFormLevelsQuery;
use Domain\Admissions\Query\ApplicationFormQuery;
use Domain\Admissions\Query\ApplicationFormsQuery;
use Domain\Admissions\Query\ApplicationReviewQuery;
use Domain\Admissions\Query\ApplicationSubmissionQuery;
use Domain\Admissions\Query\ApplicationSubmissionReceiptQuery;
use Domain\Admissions\Query\SubmittedApplicationQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisFormBuilderController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function listing(ServerRequest $request): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new ApplicationFormsQuery(
            $query->search(maximum: 80),
            $query->optionalText('state', 16) ?? 'all',
            $query->optionalId('after'),
        )));
    }

    public function levels(): ResponseInterface
    {
        return new JsonResponse(['items' => $this->queries->execute(new ApplicationFormLevelsQuery())]);
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ApplicationFormQuery(new EntityId($id))));
    }

    public function active(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ActiveApplicationFormQuery(new EntityId($id)))
            + ['submission_id' => EntityId::generate()->value, 'application_program_id' => $id]);
    }

    /** Saves the draft, then reads the saved form back by its identifier. */
    public function save(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['fields'] ?? null) || !array_is_list($body['fields'])) {
            throw new InvalidArgumentException('Form fields are required.');
        }
        $fields = [];
        $layout = $body['layout'] ?? [];
        if (!is_array($layout) || !array_is_list($layout)) {
            throw new InvalidArgumentException('The form layout must be a list of containers.');
        }
        foreach ($body['fields'] as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('Each field must be an object.');
            }
            $field = [];
            foreach ($raw as $key => $value) {
                if (!is_string($key)) {
                    throw new InvalidArgumentException('Invalid field configuration.');
                }
                $field[$key] = $value;
            }
            $fields[] = $field;
        }
        $existing = $f->optionalId('id');
        $created = EntityId::generate();
        $this->commands->execute(new SaveApplicationFormCommand(
            form: $existing,
            newForm: $created,
            program: $f->optionalId('program_id'),
            name: $f->text('name'),
            fields: $fields,
            version: $f->optionalInteger('version'),
            academicLevel: $f->optionalId('academic_level_id'),
            layout: $layout,
        ));
        return new JsonResponse($this->queries->execute(new ApplicationFormQuery($existing ?? $created)), 201);
    }

    public function publish(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(
            new PublishApplicationFormCommand(new EntityId($id), FormInput::from($request)->integer('version')),
        );
        return new JsonResponse(['status' => 'published']);
    }

    public function disable(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(
            new DisableApplicationFormCommand(new EntityId($id), FormInput::from($request)->id('form_id')),
        );
        return new JsonResponse(['status' => 'disabled']);
    }

    public function disableLevel(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new DisableApplicationFormCommand(
            new EntityId($id),
            FormInput::from($request)->id('form_id'),
            academicLevel: true,
        ));
        return new JsonResponse(['status' => 'disabled']);
    }

    public function receipt(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body) || (array_key_exists('expected', $body) && !is_array($body['expected']))) {
            throw new InvalidArgumentException('Invalid submission review.');
        }
        return new JsonResponse($this->queries->execute(new ApplicationSubmissionReceiptQuery(
            $input->id('submission_id'),
            $input->id('person_id'),
            $body['expected'] ?? null,
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    /** Submits under the caller's submission identifier, then reads back the application it created. */
    public function submit(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['answers'] ?? null)) {
            throw new InvalidArgumentException('Application answers are required.');
        }
        $submission = $f->id('submission_id');
        $person = $f->id('person_id');
        $this->commands->execute(new SubmitApplicationCommand(
            $submission,
            new EntityId($id),
            $person,
            $f->id('entry_term_id'),
            $body['answers'],
            $f->optionalId('program_id'),
        ));
        $application = $this->queries->execute(new SubmittedApplicationQuery($submission, $person));
        return new JsonResponse([
            'id' => $application->value,
            'submission_id' => $submission->value,
            'status' => 'submitted',
        ], 201);
    }

    public function reviewApplication(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ApplicationReviewQuery(new EntityId($id))));
    }

    public function submission(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ApplicationSubmissionQuery(new EntityId($id))));
    }
}
