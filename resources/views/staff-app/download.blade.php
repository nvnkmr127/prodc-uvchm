@extends('layouts.app')

@section('title', 'UVCHM Staff App Download')

@section('content')
<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-mobile-alt mr-2"></i>UVCHM Staff Android App</h5>
                    <span class="badge badge-light">v{{ $latestVersion }}</span>
                </div>
                <div class="card-body">
                    <p class="mb-3">
                        Download the official UVCHM Staff APK (version <strong>{{ $latestVersion }}</strong>) for Android.
                        This page is restricted to signed-in staff members.
                    </p>

                    @if($downloadUrl !== '')
                        <a href="{{ $downloadUrl }}" class="btn btn-success btn-lg mb-4" rel="noopener">
                            <i class="fas fa-download mr-2"></i>Download Staff APK (v{{ $latestVersion }})
                        </a>
                    @else
                        <div class="alert alert-warning mb-4">
                            The Staff APK download link has not been configured yet. Please contact the administrator.
                        </div>
                    @endif

                    <h6 class="font-weight-bold">Install Steps</h6>
                    <ol class="mb-0">
                        <li>Tap <strong>Download Staff APK</strong> above and wait for the file to finish downloading.</li>
                        <li>Open the downloaded <code>.apk</code> file from your browser downloads or notification shade.</li>
                        <li>If prompted, allow your browser or Files app to <strong>Install unknown apps</strong> in Android Settings.</li>
                        <li>Tap <strong>Install</strong>, then open <strong>UVCHM Staff</strong> and sign in with your staff email and password.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
