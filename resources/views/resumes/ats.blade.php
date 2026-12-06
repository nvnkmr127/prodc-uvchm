@php
    $accents = [
        1 => '#1e3a8a', 2 => '#0f766e', 3 => '#334155', 4 => '#7c2d12',
        5 => '#1d4ed8', 6 => '#047857', 7 => '#4338ca', 8 => '#be123c',
        9 => '#0369a1', 10 => '#4d7c0f', 11 => '#6d28d9', 12 => '#111827',
    ];
    $accent = $accents[$templateNo] ?? '#1e3a8a';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; line-height: 1.45; margin: 28px; }
        h1 { font-size: 20px; margin: 0 0 4px 0; color: {{ $accent }}; }
        .meta { font-size: 10px; color: #4b5563; margin-bottom: 14px; border-bottom: 2px solid {{ $accent }}; padding-bottom: 8px; }
        h2 { font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; color: {{ $accent }}; border-bottom: 1px solid #d1d5db; padding-bottom: 2px; margin: 14px 0 6px 0; }
        ul { margin: 4px 0 8px 18px; padding: 0; }
        li { margin-bottom: 3px; }
        p { margin: 4px 0 8px 0; }
    </style>
</head>
<body>
    <h1>{{ $profile['full_name'] ?? $student->name }}</h1>
    <div class="meta">
        {{ $profile['headline'] ?? 'Hospitality Candidate' }}
        @if(!empty($profile['phone'])) · {{ $profile['phone'] }} @endif
        @if(!empty($profile['email'])) · {{ $profile['email'] }} @endif
    </div>

    @if(!empty($resume->ai_summary))
        <h2>Career Summary</h2>
        <p>{!! nl2br(e($resume->ai_summary)) !!}</p>
    @endif

    <h2>Education</h2>
    <p>
        <strong>{{ $profile['course'] ?? 'Diploma in Hotel Management' }}</strong> — UVCHM<br>
        @if(!empty($profile['enrollment_number'])) Enrollment: {{ $profile['enrollment_number'] }} @endif
        @if(!empty($profile['attendance_percentage'])) · Attendance: {{ $profile['attendance_percentage'] }}% @endif
    </p>

    @if(!empty($profile['ojt_experience']))
        <h2>Industrial Training (OJT)</h2>
        <ul>
            @foreach($profile['ojt_experience'] as $exp)
                <li><strong>{{ $exp['hotel'] ?? '' }}</strong> — {{ $exp['department'] ?? '' }} ({{ $exp['date'] ?? '' }})</li>
            @endforeach
        </ul>
    @endif

    @if(!empty($profile['skills']))
        <h2>Skills</h2>
        <p>{{ implode(' · ', (array) $profile['skills']) }}</p>
    @endif

    @if(!empty($profile['languages']))
        <h2>Languages</h2>
        <p>{{ implode(', ', (array) $profile['languages']) }}</p>
    @endif
</body>
</html>
