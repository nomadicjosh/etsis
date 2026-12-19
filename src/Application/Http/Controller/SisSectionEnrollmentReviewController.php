<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Query\SectionEnrollmentReviewQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisSectionEnrollmentReviewController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new SectionEnrollmentReviewQuery(
                $f->optionalText("state", 8) ?? "below",
                $f->search("search", 80),
                $f->boolean("include_inactive"),
                $f->optionalId("term_id"),
                $f->optionalId("after"),
            )),
        );
    }
}
