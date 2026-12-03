<?php

declare(strict_types=1);

namespace Domain\User\Validator;

use Codefy\Framework\Dto\Attribute\UseDto;
use Domain\User\Dto\StoreUserData;
use Domain\User\Enum\UserRole;

#[UseDto(StoreUserData::class)]
final class RegisterUserValidator extends StoreUserValidator
{
    private ?string $prospectUsername = null;

    public function authorize(): bool
    {
        return $this->request->getMethod() === 'POST';
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return array_replace(parent::rules(), [
            'first_name' => 'required|string|min:1|max:191',
            'last_name' => 'required|string|min:1|max:191',
            'email' => 'required|email|max:191',
        ]);
    }

    protected function prepareForValidation(): void
    {
        // Only the POST body supplies account facts. Query parameters, files and identity/role hints cannot.
        $body = $this->request->getParsedBody();
        $values = [];
        foreach (['first_name', 'middle_name', 'last_name', 'email', 'password'] as $field) {
            $value = is_array($body) ? ($body[$field] ?? '') : '';
            if (
                !is_string($value) || strlen($value) > ($field === 'password' ? 4096 : 764)
                || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $value)
            ) {
                throw new \Domain\Shared\Exception\ValidationException([]);
            }
            $values[$field] = $field === 'password' ? $value : trim($value);
        }
        $values['email'] = strtolower($values['email']);
        $this->prospectUsername ??= 'p_' . strtr(bin2hex(random_bytes(9)), '0123456789', 'ghijklmnop');
        $values['username'] = $this->prospectUsername;
        if ($values['middle_name'] === '') {
            unset($values['middle_name']);
        }
        $values['role'] = UserRole::USER->value;
        $this->data = $values;
    }
}
