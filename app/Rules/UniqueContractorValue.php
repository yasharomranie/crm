<?php

namespace App\Rules;

use App\Models\Contractor;
use App\Support\IranianIdentity;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A contractor's name (spelling-insensitive) or national id may exist only
 * once per company - and once among the shared ones. The same real contractor
 * working for two companies is two rows, one per company.
 */
class UniqueContractorValue implements ValidationRule
{
    public function __construct(
        private string $column,
        private ?int $companyId,
        private ?int $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $lookup = $this->column === 'name_key' ? IranianIdentity::nameKey((string) $value) : IranianIdentity::digits((string) $value);

        if ($lookup === null) {
            return;
        }

        $query = Contractor::query()->where($this->column, $lookup);

        $this->companyId === null ? $query->whereNull('company_id') : $query->where('company_id', $this->companyId);

        if ($this->ignoreId !== null) {
            $query->whereKeyNot($this->ignoreId);
        }

        if ($query->exists()) {
            $fail($this->column === 'name_key'
                ? 'پیمانکاری با همین نام برای این شرکت (یا در لیست مشترک) قبلاً ثبت شده است.'
                : 'پیمانکاری با همین شناسه برای این شرکت (یا در لیست مشترک) قبلاً ثبت شده است.');
        }
    }
}
