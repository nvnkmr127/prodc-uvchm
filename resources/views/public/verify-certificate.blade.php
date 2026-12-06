<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate Verification — UVCHM</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f8fafc; color: #0f172a; padding: 32px 16px; }
        .card { max-width: 520px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; background: #dcfce7; color: #166534; }
        .badge-invalid { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
    <div class="card">
        @if($certificate)
            <span class="badge">Verified Certificate</span>
            <h1 style="margin: 12px 0 4px;">{{ $certificate->owner?->getAttribute('name') ?? 'Recipient' }}</h1>
            <p style="margin: 0 0 12px; color: #475569;">
                {{ $certificate->kind === 'online' ? 'Online course completion' : 'UVCHM College Certificate' }}
            </p>
            <p><strong>Course:</strong> {{ $certificate->course?->title }}</p>
            <p><strong>Issued:</strong> {{ $certificate->issued_at->timezone('Asia/Kolkata')->format('d M Y') }}</p>
            <p><strong>Code:</strong> {{ $certificate->verify_code }}</p>
        @else
            <span class="badge badge-invalid">Not Found</span>
            <h1 style="margin: 12px 0 4px;">Invalid Verification Code</h1>
            <p style="color: #475569;">No certificate matches code <strong>{{ $code }}</strong>.</p>
        @endif
    </div>
</body>
</html>
