<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Codefy\QueryBus\QueryBus;
use Domain\Lms\Exception\MoodleConnectionUnavailableException;
use Domain\Lms\Query\MoodleConnectionCheckQuery;
use Domain\Lms\Query\MoodleConnectionStatusQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;

final readonly class SisMoodleController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function status(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new MoodleConnectionStatusQuery()));
    }

    public function check(): ResponseInterface
    {
        try {
            return new JsonResponse($this->queries->execute(new MoodleConnectionCheckQuery()));
        } catch (MoodleConnectionUnavailableException $exception) {
            return new JsonResponse(["error" => $exception->getMessage()], 503);
        }
    }
}
