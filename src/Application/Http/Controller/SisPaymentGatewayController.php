<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Payments\Command\ConfirmPaymentGatewaySetupCommand;
use Domain\Payments\Command\StagePaymentGatewaySetupReviewCommand;
use Domain\Payments\Query\PaymentGatewayAssetsQuery;
use Domain\Payments\Query\PaymentGatewayDirectoryQuery;
use Domain\Payments\Query\PaymentGatewayRoutingQuery;
use Domain\Payments\Query\PaymentGatewaySetupRecordQuery;
use Domain\Payments\Query\PaymentGatewaySetupResultQuery;
use Domain\Payments\Query\StagedPaymentGatewaySetupReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisPaymentGatewayController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    private function response(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff']);
    }

    public function directory(ServerRequest $request, string $kind): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->response(
            $this->queries->execute(new PaymentGatewayDirectoryQuery($kind, $f->optionalId('after'))),
        );
    }

    public function show(string $id): ResponseInterface
    {
        return $this->response($this->queries->execute(new PaymentGatewaySetupRecordQuery(new EntityId($id))));
    }

    public function routing(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->response(
            $this->queries->execute(new PaymentGatewayRoutingQuery($f->text('purpose', 16), $f->text('currency', 3))),
        );
    }

    public function assets(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->response(
            $this->queries->execute(new PaymentGatewayAssetsQuery($f->text('currency', 3), $f->optionalId('after'))),
        );
    }

    public function review(ServerRequest $request, string $kind): ResponseInterface
    {
        $f = FormInput::from($request);
        $data = match ($kind) {
            'connection' => ['id' => $f->optionalId('id')?->value, 'version' => $f->integer('version', 0),
                'name' => $f->text('name', 120), 'enabled' => $f->boolean('enabled'), 'live' => $f->boolean('live'),
                'currency' => $f->text('currency', 3), 'asset_id' => $f->id('asset_id')->value,
                'collection' => $f->optionalText('collection', 8) ?? 'card',
                'secret' => $f->search('secret', 512), 'webhook' => $f->search('webhook', 512)],
            'route' => ['purpose' => $f->text('purpose', 16), 'currency' => $f->text('currency', 3),
                'connection_id' => $f->requiredNullableId('connection_id')?->value,
                'alternate_connection_id' => $f->optionalId('alternate_connection_id')?->value,
                'version' => $f->integer('version', 0)],
            'asset' => ['code' => $f->text('code', 80), 'title' => $f->text('title'),
                'currency' => $f->text('currency', 3)],
            'classification' => ['id' => $f->id('id')->value, 'kind' => $f->text('kind', 16)],
            default => throw new \InvalidArgumentException(),
        };
        $review = EntityId::generate();
        $this->commands->execute(
            new StagePaymentGatewaySetupReviewCommand($review, $kind, $data, $f->bodyText('reason')),
        );
        return $this->response($this->queries->execute(new StagedPaymentGatewaySetupReviewQuery($review)));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $review = $f->id('review_id');
        $token = $f->text('review_token', 8192);
        $this->commands->execute(new ConfirmPaymentGatewaySetupCommand($review, $token));
        return $this->response($this->queries->execute(new PaymentGatewaySetupResultQuery($review, $token)));
    }
}
