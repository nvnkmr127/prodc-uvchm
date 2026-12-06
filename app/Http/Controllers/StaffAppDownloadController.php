<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\SignedFile;
use Illuminate\View\View;

class StaffAppDownloadController extends Controller
{
    public function show(): View
    {
        $latestVersion = (string) Setting::get('mobile_staff_latest_version', '1.0.0');
        $apkSetting = trim((string) Setting::get('staff_apk_url', ''));

        $downloadUrl = '';
        if ($apkSetting !== '') {
            $downloadUrl = str_starts_with($apkSetting, 'http://') || str_starts_with($apkSetting, 'https://')
                ? $apkSetting
                : SignedFile::url($apkSetting, 300);
        }

        return view('staff-app.download', compact('latestVersion', 'downloadUrl'));
    }
}
