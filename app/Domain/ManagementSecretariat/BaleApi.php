<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\SecretariatBaleSetting;
use Illuminate\Support\Facades\Http;

/** Dedicated bot only; never log token-bearing URLs, exceptions, raw payloads or responses. */
final class BaleApi
{
    public function request(SecretariatBaleSetting $setting,string $method,array $body=[]): ?array
    {
        if (! in_array($method,['getMe','getWebhookInfo','getUpdates','sendMessage','answerCallbackQuery'],true)) { return null; }
        $token=$setting->token;
        if (! is_string($token) || ! preg_match('/^[0-9]{1,20}:[A-Za-z0-9_-]{10,150}$/D',$token)) { return null; }
        try {
            $response=Http::acceptJson()->timeout(12)->withOptions(['allow_redirects'=>false])
                ->post('https://tapi.bale.ai/bot'.$token.'/'.$method,$body);
            $json=$response->json();
            return $response->successful() && is_array($json) && ($json['ok']??false)===true ? $json : null;
        } catch (\Throwable) { return null; }
    }

    public function send(SecretariatBaleSetting $setting,string $chat,string $text): bool
    {
        if (! preg_match('/^\d{1,20}$/D',$chat)) { return false; }
        return $this->request($setting,'sendMessage',['chat_id'=>$chat,'text'=>mb_substr($text,0,3500)])!==null;
    }
}
