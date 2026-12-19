<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Person\Command\ConfirmPersonPhotoCommand;
use Domain\Person\Command\DiscardPersonPhotoCommand;
use Domain\Person\Command\StagePersonPhotoCommand;
use Domain\Person\Command\StagePhotoImportCommand;
use Domain\Person\Query\PersonPhotoConfirmationQuery;
use Domain\Person\Query\PersonPhotoContentQuery;
use Domain\Person\Query\PersonPhotoDraftQuery;
use Domain\Person\Query\PersonPhotoQuery;
use Domain\Person\Query\PersonPhotoReceiptQuery;
use Domain\Person\Query\PhotoImportPlanQuery;
use Domain\Person\Query\PhotoImportPrivacyQuery;
use Domain\Person\Query\StagedPhotoImportQuery;
use Domain\Person\ValueObject\PhotoUploadLimits;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UploadedFileInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class PersonPhotoController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function view(ServerRequest $request, ?string $id = null): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new PersonPhotoQuery($this->person($request, $id), $id !== null)),
        );
    }

    /** @return array{0: string, 1: string} */
    private function upload(ServerRequest $request, int $maximum): array
    {
        $file = $request->getUploadedFiles()["photo"] ?? null;
        if (
            !($file instanceof UploadedFileInterface) ||
            $file->getError() !== UPLOAD_ERR_OK ||
            ($file->getSize() ?? $maximum + 1) > $maximum
        ) {
            throw new ValidationException([
                [
                    "field" => "photo",
                    "message" =>
                        trans("Choose one photo or archive within the stated size limit."),
                ],
            ]);
        }
        $stream = $file->getStream();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        return [$stream->read($maximum + 1), $file->getClientFilename() ?? ""];
    }

    /** Stages the draft, then reads it back with its review token. */
    public function review(
        #[\SensitiveParameter] ServerRequest $request,
        ?string $id = null,
    ): ResponseInterface {
        $form = FormInput::from($request);
        $source = $form->text("source", 16);
        [$bytes, $filename] = in_array($source, ["upload", "camera"], true)
        ? $this->upload($request, PhotoUploadLimits::IMAGE)
        : ["", ""];
        $person = $this->person($request, $id);
        $draft = EntityId::generate();
        $this->commands->execute(new StagePersonPhotoCommand(
            draft: $draft,
            person: $person,
            staff: $id !== null,
            version: $form->integer("version", 0),
            source: $source,
            reason: $form->bodyText("reason"),
            bytes: $bytes,
            filename: $filename,
            consent: $form->boolean("consent"),
        ));
        return new JsonResponse($this->queries->execute(new PersonPhotoDraftQuery($person, $id !== null, $draft)));
    }

    public function receipt(#[\SensitiveParameter] ServerRequest $request, ?string $id = null): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse(['receipt' => $this->queries->execute(new PersonPhotoReceiptQuery(
            $this->person($request, $id),
            $id !== null,
            $form->id('draft_id'),
            $form->has('review_token') ? $form->text('review_token', 8192) : null,
        ))]);
    }

    /** Records the draft, then reads back the recorded outcome under the same review token. */
    public function confirm(
        #[\SensitiveParameter] ServerRequest $request,
        ?string $id = null,
    ): ResponseInterface {
        $form = FormInput::from($request);
        $person = $this->person($request, $id);
        $draft = $form->id("draft_id");
        $token = $form->text("review_token", 8192);
        $this->commands->execute(new ConfirmPersonPhotoCommand($person, $id !== null, $draft, $token));
        return new JsonResponse(
            $this->queries->execute(new PersonPhotoConfirmationQuery($person, $id !== null, $draft, $token)),
        );
    }

    public function content(
        ServerRequest $request,
        ?string $id = null,
        ?string $draft = null,
    ): ResponseInterface {
        $bytes = $this->queries->execute(new PersonPhotoContentQuery(
            $this->person($request, $id),
            $id !== null,
            $draft === null ? null : new EntityId($draft),
        ));
        $stream = new Stream("php://memory", "w+");
        $stream->write($bytes);
        $stream->rewind();
        return new Response($stream, 200, [
            "Content-Type" => "image/jpeg",
            "Content-Disposition" => 'inline; filename="photo.jpg"',
            "X-Content-Type-Options" => "nosniff",
            "Cross-Origin-Resource-Policy" => "same-origin",
            "Referrer-Policy" => "no-referrer",
            "Cache-Control" => "private, no-store",
            "Content-Security-Policy" =>
                "sandbox; default-src 'none'; frame-ancestors 'none'",
        ]);
    }

    public function discard(
        ServerRequest $request,
        ?string $id = null,
    ): ResponseInterface {
        $this->commands->execute(new DiscardPersonPhotoCommand(
            $this->person($request, $id),
            $id !== null,
            FormInput::from($request)->id("draft_id"),
        ));
        return new JsonResponse(["discarded" => true]);
    }

    public function importPrivacy(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PhotoImportPrivacyQuery(new EntityId($id))));
    }

    /** Shows unmatched archives as a plan; stages a ready archive, then reads back its review. */
    public function importReview(
        #[\SensitiveParameter] ServerRequest $request,
    ): ResponseInterface {
        [$bytes, $filename] = $this->upload($request, PhotoUploadLimits::ARCHIVE);
        $form = FormInput::from($request);
        $match = $form->text("match", 8);
        $reason = $form->bodyText("reason");
        $plan = $this->queries->execute(new PhotoImportPlanQuery($bytes, $filename, $match, $reason));
        if ($plan["ready"] !== true) {
            return new JsonResponse($plan);
        }
        $archive = EntityId::generate();
        $this->commands->execute(new StagePhotoImportCommand($archive, $bytes, $filename, $match, $reason));
        return new JsonResponse($this->queries->execute(new StagedPhotoImportQuery($archive)));
    }

    /** The owner's own person when no staff path id is given. */
    private function person(ServerRequest $request, ?string $id): ?EntityId
    {
        return $id === null ? FormInput::profileOwner($request) : new EntityId($id);
    }
}
