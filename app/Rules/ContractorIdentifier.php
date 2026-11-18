<?php

namespace App\Rules;

use App\Enums\ContractorType;
use App\Support\IranianIdentity;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Checks the contractor's national id/code against its type (a person's
 * 10-digit کد ملی with check digit; a company's 11-digit شناسه ملی), or an
 * IBAN. Blank is fine - these fields are optional.
 */
class ContractorIdentifier implements ValidationRule
{
    public const NATIONAL_ID = 'national_id';

    public const IBAN = 'iban';

    public function __construct(private string $kind, private ContractorType|string|null $type = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        if ($this->kind === self::IBAN) {
            if (! IranianIdentity::isValidIban((string) $value)) {
                $fail('شمارهٔ شبا معتبر نیست؛ باید با IR شروع شود و ۲۶ کاراکتر باشد.');
            }

            return;
        }

        $type = $this->type instanceof ContractorType ? $this->type : ContractorType::tryFrom((string) $this->type);

        if ($type === ContractorType::Individual) {
            if (! IranianIdentity::isValidNationalCode((string) $value)) {
                $fail('کد ملی معتبر نیست؛ باید ۱۰ رقم و با رقم کنترل درست باشد.');
            }

            return;
        }

        if (! IranianIdentity::isValidLegalNationalId((string) $value)) {
            $fail('شناسهٔ ملی شرکت باید ۱۱ رقم باشد.');
        }
    }
}
