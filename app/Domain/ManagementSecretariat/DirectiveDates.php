<?php

namespace App\Domain\ManagementSecretariat;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;

final class DirectiveDates
{
    /** Strict Jalali local date/time; ISO is accepted for existing integrations, not shown to users. */
    public static function parse(string $value,string $field='newDue'): string
    {
        $value=trim(strtr($value,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']));
        try {
            if (preg_match('/^(\d{4}\/\d{2}\/\d{2}) (\d{2}:\d{2})$/D',$value,$m)) {
                if ((int)substr($m[1],0,4)<1300 || (int)substr($m[1],0,4)>1500) { throw new \RuntimeException; }
                $day=Jalalian::fromFormat('Y/m/d',$m[1])->toCarbon();
                if (Jalalian::fromCarbon($day)->format('Y/m/d')!==$m[1]) { throw new \RuntimeException; }
                [$h,$min]=array_map('intval',explode(':',$m[2]));
                if ($h>23 || $min>59) { throw new \RuntimeException; }
                return Carbon::instance($day)->setTimezone('Asia/Tehran')->setTime($h,$min)->toIso8601String();
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?(?:[+-]\d{2}:\d{2}|Z)?$/D',$value)) {
                $parsed=Carbon::parse($value,'Asia/Tehran');
                if ($parsed->format('Y-m-d')!==substr($value,0,10)) { throw new \RuntimeException; }
                return $parsed->toIso8601String();
            }
        } catch (\Throwable) {}
        throw ValidationException::withMessages([$field=>'تاریخ و ساعت شمسی معتبر را با قالب ۱۴۰۵/۱۰/۰۷ ۱۲:۳۰ وارد کنید.']);
    }
}
