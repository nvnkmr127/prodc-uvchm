<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; text-align: center; padding: 48px; border: 8px double #1e3a8a; color: #111827; }
        .subtitle { font-size: 13px; text-transform: uppercase; letter-spacing: 2px; color: #1e3a8a; margin-bottom: 12px; }
        h1 { font-size: 30px; margin: 12px 0; }
        .name { font-size: 24px; font-weight: bold; color: #0f766e; margin: 18px 0; }
        .course { font-size: 18px; font-weight: bold; margin: 12px 0; }
        .meta { margin-top: 32px; font-size: 11px; color: #4b5563; }
    </style>
</head>
<body>
    <div class="subtitle">
        {{ $kind === 'online' ? 'Online course completion' : 'UVCHM College Certificate of Completion' }}
    </div>
    <h1>Certificate of Completion</h1>
    <p>This is to certify that</p>
    <div class="name">{{ $recipientName }}</div>
    <p>has successfully completed</p>
    <div class="course">{{ $courseTitle }}</div>
    <div class="meta">
        Issued on {{ $issuedAt->format('d M Y') }}<br>
        Verification Code: <strong>{{ $verifyCode }}</strong> · Verify at {{ $verifyUrl }}
    </div>
</body>
</html>
