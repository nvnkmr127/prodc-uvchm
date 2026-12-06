<?php

namespace App\Http\Controllers;

use App\Models\StudentCertificate;
use Illuminate\View\View;

class PublicVerifyController extends Controller
{
    public function show(string $code): View
    {
        $certificate = StudentCertificate::query()
            ->where('verify_code', strtoupper(trim($code)))
            ->with(['owner', 'course:id,title'])
            ->first();

        return view('public.verify-certificate', [
            'certificate' => $certificate,
            'code' => strtoupper(trim($code)),
        ]);
    }
}
