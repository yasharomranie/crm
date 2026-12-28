<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\SecretariatMembership;
use App\Models\User;

final class SecretariatTraining
{
    private const PERMISSIONS=['dashboard'=>'management-secretariat-dashboard','create'=>'management-directive-create','assistant'=>'management-secretariat-assistant','reports'=>'management-secretariat-reports','setup'=>'management-secretariat-setup'];

    public static function allowed(User $user,array $lesson): bool
    {
        $section=$lesson['section']??'';
        $permission=self::PERMISSIONS[$section]??null;
        if (! $permission || ! $user->is_active || ! $user->can($permission.'.access')) { return false; }
        if ($section==='setup') { return SecretariatSetup::canConfigure($user); }
        if ($section==='create') { return SecretariatMembership::where('user_id',$user->id)->where('is_active',true)->whereIn('role',['chair','internal_manager'])->exists(); }
        return SecretariatMembership::where('user_id',$user->id)->where('is_active',true)->exists();
    }

    public static function available(User $user,?string $section=null): array
    {
        $result=[];
        foreach (config('secretariat-training',[]) as $id=>$lesson) {
            $id=str_pad((string)$id,2,'0',STR_PAD_LEFT);
            if (($section===null || $lesson['section']===$section) && self::allowed($user,$lesson)) {
                $result[$id]=$lesson+['ready'=>self::ready($id)];
            }
        }
        return $result;
    }

    public static function file(string $id,string $type): string
    {
        abort_unless(preg_match('/^\d{2}$/D',$id) && in_array($type,['mp4','vtt'],true) && isset(config('secretariat-training',[])[$id]),404);
        return resource_path('secretariat-training/'.$id.'.'.$type);
    }

    public static function ready(string $id): bool
    {
        return is_file(self::file($id,'mp4')) && is_file(self::file($id,'vtt')) && filesize(self::file($id,'mp4'))>1024;
    }
}
