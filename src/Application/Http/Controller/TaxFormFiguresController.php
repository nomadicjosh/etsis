<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\Command\AdjustTaxFormCommand;
use Domain\Finance\Command\ClassifyTaxChargeCommand;
use Domain\Finance\Command\SaveTaxFilerCommand;
use Domain\Finance\Query\TaxFilerQuery;
use Domain\Finance\Query\TaxFormCopyQuery;
use Domain\Finance\Query\TaxFormExportQuery;
use Domain\Finance\Query\TaxFormFiguresQuery;
use Domain\Finance\Query\TaxFormStudentFiguresQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

/** Staff 1098-T figures, student copies, filer details and the reasoned filer export. */
final readonly class TaxFormFiguresController
{
    private const array PRIVATE = ['Cache-Control' => 'private, no-store'];

    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, self::PRIVATE);
    }

    private function year(FormInput $input): int
    {
        return $input->integer('year', 2000, 9998);
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new TaxFormFiguresQuery($this->year($query), $query->optionalId('after')),
        ));
    }

    public function student(ServerRequest $request, string $student): ResponseInterface
    {
        return $this->json($this->queries->execute(new TaxFormStudentFiguresQuery(
            $this->year(new FormInput($request->getQueryParams())),
            new EntityId($student),
        )));
    }

    public function copy(ServerRequest $request, string $student): ResponseInterface
    {
        return $this->json($this->queries->execute(new TaxFormCopyQuery(
            $this->year(new FormInput($request->getQueryParams())),
            new EntityId($student),
        )));
    }

    public function filer(): ResponseInterface
    {
        return $this->json($this->queries->execute(new TaxFilerQuery()));
    }

    public function saveFiler(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        $fields = [];
        foreach (
            ['ein', 'contact_phone', 'address_line1', 'address_line2', 'city', 'region', 'postal_code',
            'country_code', 'half_time_bands', 'graduate_levels'] as $field
        ) {
            $value = $request->getParsedBody()[$field] ?? '';
            $fields[$field] = is_string($value) && mb_strlen($value) <= 400 ? $value : '';
        }
        $this->commands->execute(new SaveTaxFilerCommand($input->integer('version', 0, 2147483646), $fields));
        return $this->filer();
    }

    public function classify(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        $this->commands->execute(new ClassifyTaxChargeCommand(
            $input->id('account_id'),
            $input->id('operation_id'),
            $input->integer('sequence', 1, 100000),
            $input->requiredBoolean('qualified'),
            $input->bodyText('reason'),
        ));
        return $this->student(
            $request->withQueryParams(['year' => (string) $input->integer('year', 2000, 9998)]),
            $input->id('student_id')->value
        );
    }

    public function adjust(ServerRequest $request, string $student): ResponseInterface
    {
        $input = FormInput::from($request);
        $exclusion = $input->optionalText('exclusion', 24);
        $this->commands->execute(new AdjustTaxFormCommand(
            new EntityId($student),
            $this->year($input),
            $input->integer('sequence', 1, 100000),
            $exclusion,
            $input->optionalBoolean('half_time'),
            $input->optionalBoolean('graduate'),
            $input->bodyText('reason'),
        ));
        return $this->student($request->withQueryParams(['year' => (string) $this->year($input)]), $student);
    }

    /** The filer export as CSV, built in process memory only, never as an unencrypted temporary file. */
    public function export(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        if (!$input->requiredBoolean('confirmed')) {
            throw new ValidationException([['field' => 'confirmed', 'message' => trans(
                'Confirm that the file is for the institution\'s filer.'
            )]]);
        }
        $year = $this->year($input);
        $export = $this->queries->execute(new TaxFormExportQuery($year, $input->bodyText('reason')));
        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('Private download storage is unavailable.');
        }
        foreach ($export['rows'] as $row) {
            fwrite($stream, implode(',', array_map(self::cell(...), $row)) . "\r\n");
        }
        $bytes = ftell($stream);
        rewind($stream);
        return new Response($stream, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="1098-t-' . $year . '.csv"',
            'Content-Length' => (string) $bytes,
            'X-Tax-Form-Count' => (string) $export['forms'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    /** Quotes every cell and keeps a spreadsheet from reading a leading symbol as a formula. */
    public static function cell(string $value): string
    {
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            $value = "'" . $value;
        }
        return '"' . str_replace('"', '""', $value) . '"';
    }
}
