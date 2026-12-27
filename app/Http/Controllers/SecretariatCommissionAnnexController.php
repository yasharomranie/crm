<?php

namespace App\Http\Controllers;

use App\Domain\ManagementSecretariat\CommissionAgenda;
use App\Enums\FormSubmissionStatus;
use App\Models\FormSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SecretariatCommissionAnnexController extends Controller
{
    /** Protected agenda annex, never embedded in the general department archive. */
    public function show(Request $request,FormSubmission $submission,CommissionAgenda $agenda): Response
    {
        abort_unless($submission->status===FormSubmissionStatus::Approved && $submission->isVisibleTo($request->user()),403);
        $entries=$agenda->visibleEntries($request->user(),$submission)->filter(fn($entry)=>$entry->state==='finalized');
        abort_unless($entries->isNotEmpty(),403);
        $html=view('form-submissions.secretariat-annex',['submission'=>$submission,'entries'=>$entries])->render();
        $headers=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
        if ($request->boolean('word')) {
            $headers+=['Content-Type'=>'application/vnd.ms-word; charset=UTF-8','Content-Disposition'=>'attachment; filename="secretariat-commission-annex-'.$submission->id.'.doc"'];
        }
        return response($html,200,$headers);
    }
}
