<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

final class SecretariatDirectiveLookup
{
    public function __construct(private readonly DirectiveAccess $access) {}

    /** Exact title/UUID requests only; broad report questions still use the report service. */
    public function request(string $text): ?array
    {
        $text=SecretariatQuestion::normalize($text);
        if (preg_match('/(ثبت نکن|پیگیری نکن|یادآوری نکن|ارسال نکن|بفرست|پیامک|بله|واتس|تلگرام|ایمیل)/u',$text)) return null;
        $mode=null;$reference='';
        if (preg_match('/^(وضعیت|جزئیات|پیگیری|یادآوری)\s+دستور\s*[:：]\s*(.+)$/u',$text,$m)) {
            $mode=in_array($m[1],['پیگیری','یادآوری'],true)?'followup':'status';$reference=$m[2];
        } elseif (preg_match('/^(وضعیت|جزئیات|پیگیری|یادآوری)\s+دستور\s+«(.+)»(?:\s+(?:کن|را بگو|رو بگو|چیست|چیه))?[؟.]?$/u',$text,$m)) {
            $mode=in_array($m[1],['پیگیری','یادآوری'],true)?'followup':'status';$reference=$m[2];
        } elseif (preg_match('/^(?:لطفا\s+)?(?:وضعیت|جزئیات|پیگیری|یادآوری)\s+(?:دستور\s+)?([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?:\s+(?:کن|را بگو|رو بگو))?[؟.]?$/iu',$text,$m)) {
            $mode=preg_match('/(پیگیری|یادآوری)/u',$text)?'followup':'status';$reference=$m[1];
        }
        if(!$mode) return null;
        $reference=preg_replace('/^[\s؟?«»]+|[\s؟?«»]+$/u','',$reference)??'';
        if ($reference==='' || mb_strlen($reference)>191) return null;
        return compact('mode','reference');
    }

    /** Bounded matching within the currently visible company; never probe global existence. */
    public function find(User $actor,int $company,string $reference,bool $assignedOnly=false,?\Closure $narrow=null): Collection
    {
        abort_unless($actor->can('management-secretariat-assistant.access') && $this->access->membership($actor,$company),403);
        if ($reference==='' || mb_strlen($reference)>191) return new Collection;
        $base=$this->access->visible($actor)->where('company_id',$company);
        if($assignedOnly)$base->where('assigned_to',$actor->id);
        if($narrow)$narrow($base);
        if (Str::isUuid($reference)) {
            $base->where('public_id',$reference);
        } else {
            // Search title literally. Match both canonical and common ZWNJ spellings,
            // not arbitrary SQL wildcards; show multiple results rather than pick one.
            $base->where(function($q) use ($reference) {
                $q->where('title',$reference);
                $q->orWhereRaw("replace(replace(replace(title, ?, ' '), ?, ?), ?, ?) = ?",["‌","ي","ی","ك","ک",$reference]);
            });
        }
        return $base->with('assignee:id,name','department:id,name','issuer:id,name')
            ->withMax('events','occurred_at')->orderByDesc('id')->limit(10)->get();
    }
}
