<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Advising\Command\SaveBookingPolicyCommand;
use Domain\Advising\Query\BookingPolicyHistoryQuery;
use Domain\Advising\Query\BookingPolicyQuery;
use Domain\Advising\Query\BookingPolicyReceiptQuery;
use Domain\Advising\Query\BookingPolicyReviewQuery;
use Domain\Advising\Query\SavedBookingPolicyQuery;
use Domain\Shared\Exception\RecordNotFoundException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class BookingPolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function handle(#[\SensitiveParameter] ServerRequest $request, string $action): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(match ($action) {
            'view' => $this->queries->execute(new BookingPolicyQuery()),
            'history' => $this->queries->execute(new BookingPolicyHistoryQuery($f->optionalInteger('before'))),
            'receipt' => $this->queries->execute(new BookingPolicyReceiptQuery($f->id('id'))),
            'review' => $this->queries->execute(
                new BookingPolicyReviewQuery($this->rules($f), $f->integer('version'), $f->bodyText('reason')),
            ),
            'save' => $this->save($f),
            default => throw new RecordNotFoundException(trans('Booking policy action not found.')),
        });
    }

    private function save(FormInput $f): array
    {
        $arguments = [$f->id('id'), $this->rules($f), $f->integer('version'), $f->bodyText('reason'),
            $f->text('review_token', 8192)];
        $this->commands->execute(new SaveBookingPolicyCommand(...$arguments));
        return $this->queries->execute(new SavedBookingPolicyQuery(...$arguments));
    }

    private function rules(FormInput $f): array
    {
        $classes = $f->optionalText('student_class_mode', 10);
        $teaching = $f->optionalText('advisor_teaching_mode', 10);
        return ['maximum_active' => $f->integer('maximum_active'), 'notice_minutes' => $f->integer('notice_minutes'),
            'horizon_days' => $f->integer('horizon_days'),
            ...$classes === null ? [] : ['student_class_mode' => $classes],
            ...$teaching === null ? [] : ['advisor_teaching_mode' => $teaching]];
    }
}
