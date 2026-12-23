<?php

declare(strict_types=1);

namespace Domain\User\Dto;

use Codefy\Framework\Dto\DataTransformer;
use Codefy\Framework\Validation\DataValidator;
use Domain\User\ValueObject\UserId;
use Qubus\ValueObjects\StringLiteral\StringLiteral;

final readonly class DestroyUserData implements DataTransformer
{
    private function __construct(
        public UserId $userId,
        #[\SensitiveParameter] public StringLiteral $reason,
    ) {
    }

    /**
     * @throws \Exception
     */
    public static function fromValidatedData(DataValidator $data): self
    {
        return new self(
            userId: UserId::fromString($data->string(key: 'user_id')),
            reason: new StringLiteral(trim($data->string(key: 'reason'))),
        );
    }
}
