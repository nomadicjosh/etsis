<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\ContentMarkup;
use Domain\Portal\Service\PortalService;

final readonly class PublishedPortalPostQueryHandler implements QueryHandler
{
    public function __construct(
        private PortalService $portal,
        private ContentMarkup $markup,
    ) {
    }

    public function handle(PublishedPortalPostQuery|Query $query): array
    {
        /** @var PublishedPortalPostQuery $query */
        $post = $this->portal->published($query->code);
        return [
            "id" => $post->id->value,
            "kind" => $post->kind,
            "code" => $post->code,
            "title" => $post->title,
            "content" =>
                $post->contentFormat === "html" ? $this->markup->sanitize($post->content) : $post->content,
            "content_format" => $post->contentFormat,
            "content_html" =>
                $post->contentFormat === "html" ? $this->markup->sanitize($post->content) : null,
        ];
    }
}
