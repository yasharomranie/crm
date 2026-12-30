<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Persist a single recent, explicitly resolved reference, not conversation text or an executable draft. */
final class SecretariatDirectiveContext
{
    private const TABLE='secretariat_directive_contexts';

    public function __construct(private readonly DirectiveAccess $access) {}

    private function available(User $actor,int $company): bool
    {
        return $actor->is_active && $actor->can('management-secretariat-assistant.access')
            && $this->access->membership($actor,$company)!==null && Schema::hasTable(self::TABLE);
    }

    public function intent(string $message): ?string
    {
        $text=SecretariatQuestion::normalize($message);
        if (preg_match('/^(?:(?:وضعیت|جزئیات) (?:همون|همان|این) (?:دستور|کار)(?: (?:چی شد|چیه|را بگو|رو بگو))?|(?:همون|همان|این) (?:دستور|کار) (?:چی شد|چطور پیش رفت))[؟.! ]*$/u',$text)) {
            return 'status';
        }
        if (preg_match('/^(?:(?:پیگیری|یادآوری) (?:همون|همان|این) (?:دستور|کار)(?: کن)?|(?:همون|همان|این) (?:دستور|کار)(?: رو| را)? (?:پیگیری|یادآوری) کن)[؟.! ]*$/u',$text)) {
            return 'followup';
        }
        return null;
    }

    public function remember(User $actor,int $company,string $publicId): void
    {
        if (!Str::isUuid($publicId)||!$this->available($actor,$company)) return;
        $record=$this->access->visible($actor)->where('company_id',$company)->where('public_id',$publicId)->first();
        if (!$record) return;
        DB::table(self::TABLE)->upsert([[
            'user_id'=>$actor->id,'company_id'=>$company,'directive_id'=>$record->id,
            'expires_at'=>now()->addDays(7),'created_at'=>now(),'updated_at'=>now(),
        ]],['user_id','company_id'],['directive_id','expires_at','updated_at']);
    }

    public function current(User $actor,int $company): ?string
    {
        if (!$this->available($actor,$company)) return null;
        $context=DB::table(self::TABLE)->where('user_id',$actor->id)->where('company_id',$company)->first();
        if (!$context) return null;
        if (now()->gte(\Illuminate\Support\Carbon::parse($context->expires_at))) {
            $this->forget($actor,$company);
            return null;
        }
        $publicId=$this->access->visible($actor)->where('company_id',$company)->whereKey($context->directive_id)->value('public_id');
        if (!$publicId) $this->forget($actor,$company);
        return $publicId;
    }

    /** Physical retention cleanup; never deletes directives or conversation entries. */
    public function pruneExpired(): int
    {
        if (!Schema::hasTable(self::TABLE)) return 0;
        return DB::table(self::TABLE)->where('expires_at','<=',now())->delete();
    }

    public function forget(User $actor,int $company): void
    {
        if (!Schema::hasTable(self::TABLE)) return;
        DB::table(self::TABLE)->where('user_id',$actor->id)->where('company_id',$company)->delete();
    }
}
