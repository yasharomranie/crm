<?php

namespace App\Models;

use App\Enums\ContractorType;
use App\Support\IranianIdentity;
use Database\Factories\ContractorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A contractor ("پیمانکار") the holding works with. Belongs to one company
 * or, with company_id null, is shared by every company. Soft-deleted rather
 * than removed, so anything that later refers to a contractor (form
 * submissions, contracts) never loses it.
 */
class Contractor extends Model
{
    /** @use HasFactory<ContractorFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The details a form's document text ("متن سند") can pull from a picked
     * contractor, as {{field_key.property}} - property => Persian label.
     *
     * @var array<string, string>
     */
    public const MERGE_PROPERTIES = [
        'name' => 'نام',
        'legal_type' => 'نوع (حقیقی/حقوقی)',
        'national_id' => 'شناسهٔ ملی / کد ملی',
        'economic_code' => 'کد اقتصادی',
        'registration_number' => 'شمارهٔ ثبت',
        'representative_name' => 'نمایندهٔ قانونی',
        'representative_role' => 'سمت نماینده',
        'phone' => 'تلفن',
        'address' => 'نشانی',
        'iban' => 'شبا',
    ];

    /**
     * Properties that are numbers, shown in Persian digits like every other
     * number in a merged document.
     *
     * @var list<string>
     */
    public const DIGIT_PROPERTIES = ['national_id', 'economic_code', 'registration_number', 'phone'];

    protected $fillable = [
        'company_id', 'legal_type', 'name', 'national_id', 'economic_code', 'registration_number',
        'phone', 'address', 'representative_name', 'representative_role', 'iban', 'notes',
        'is_active', 'is_verified', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'legal_type' => ContractorType::class,
            'company_id' => 'integer',
            'is_active' => 'boolean',
            'is_verified' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // One spelling per identifier, so the same contractor typed two ways
        // is recognised as one (see IranianIdentity).
        static::saving(function (self $contractor) {
            $contractor->name = trim((string) $contractor->name);
            $contractor->name_key = IranianIdentity::nameKey($contractor->name);
            $contractor->national_id = IranianIdentity::digits($contractor->national_id);
            $contractor->economic_code = IranianIdentity::digits($contractor->economic_code);
            $contractor->registration_number = IranianIdentity::digits($contractor->registration_number);
            $contractor->iban = IranianIdentity::normalizeIban($contractor->iban);
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Contractors a form of $companyId may pick from: that company's own and
     * the shared ones. A null company means "any company's" - nothing is
     * narrowed.
     *
     * @param  Builder<Contractor>  $query
     * @return Builder<Contractor>
     */
    public function scopeAvailableTo(Builder $query, ?int $companyId): Builder
    {
        if ($companyId === null) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('company_id', $companyId)->orWhereNull('company_id'));
    }

    /**
     * @param  Builder<Contractor>  $query
     * @return Builder<Contractor>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Identifying details as a flat map - what a form copies into a
     * submission so a later edit of the contractor never rewrites an
     * already signed one.
     *
     * @return array<string, string|null>
     */
    public function snapshot(): array
    {
        return [
            'name' => $this->name,
            'legal_type' => $this->legal_type?->getLabel(),
            'national_id' => $this->national_id,
            'economic_code' => $this->economic_code,
            'registration_number' => $this->registration_number,
            'phone' => $this->phone,
            'address' => $this->address,
            'representative_name' => $this->representative_name,
            'representative_role' => $this->representative_role,
            'iban' => $this->iban,
        ];
    }
}
