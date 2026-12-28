<?php

namespace App\Http\Controllers;

use App\Domain\ManagementSecretariat\DirectiveExtras;
use Illuminate\Http\Request;

class ManagementDirectiveAttachmentController extends Controller
{
    public function show(Request $request, int $attachment, DirectiveExtras $extras)
    {
        return $extras->download($request->user(),$attachment);
    }
}
