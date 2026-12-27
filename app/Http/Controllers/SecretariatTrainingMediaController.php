<?php

namespace App\Http\Controllers;

use App\Domain\ManagementSecretariat\SecretariatTraining;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SecretariatTrainingMediaController extends Controller
{
    public function show(Request $request,string $lesson,string $type): BinaryFileResponse
    {
        $entry=config('secretariat-training',[])[$lesson]??null;
        abort_unless($entry && SecretariatTraining::allowed($request->user(),$entry),403);
        abort_unless(SecretariatTraining::ready($lesson),404);
        return response()->file(SecretariatTraining::file($lesson,$type),[
            'Content-Type'=>$type==='mp4'?'video/mp4':'text/vtt; charset=utf-8','Cache-Control'=>'private, max-age=3600',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
