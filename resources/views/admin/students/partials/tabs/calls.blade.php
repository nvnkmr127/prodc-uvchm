@php
    $studentCalls = \App\Models\CallLog::query()
        ->whereHas('links', fn ($q) => $q->where('student_id', $student->id))
        ->with(['user:id,name', 'followUp', 'recording'])
        ->orderByDesc('started_at')
        ->limit(50)
        ->get();
@endphp

<div class="tab-pane fade" id="calls" role="tabpanel" aria-labelledby="calls-tab">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="font-weight-bold text-primary mb-0">Calls (Student &amp; Parents)</h6>
        <a href="{{ route('admin.calls.index') }}" class="btn btn-sm btn-outline-primary">All Calls</a>
    </div>

    @if($studentCalls->isEmpty())
        <p class="text-muted mb-0">No synced calls recorded for this student or their parents yet.</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>Staff</th>
                        <th>Direction</th>
                        <th>Number</th>
                        <th>Duration</th>
                        <th>Note / Recording</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($studentCalls as $call)
                        <tr>
                            <td>{{ $call->started_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                            <td>{{ $call->user->name ?? '—' }}</td>
                            <td>
                                <span class="badge badge-{{ $call->direction === 'incoming' && $call->duration_seconds === 0 ? 'danger' : 'info' }}">
                                    {{ ucfirst($call->direction) }}{{ $call->direction === 'incoming' && $call->duration_seconds === 0 ? ' (Missed)' : '' }}
                                </span>
                            </td>
                            <td>***{{ $call->phone_last4 ?? '????' }}</td>
                            <td>{{ $call->duration_seconds }}s</td>
                            <td>
                                @if($call->followUp)
                                    <div class="small">{{ $call->followUp->notes }}</div>
                                @endif
                                @if($call->recording && ((int) $call->user_id === (int) auth()->id() || auth()->user()?->can('listen call recordings')))
                                    <a href="{{ route('admin.calls.index', ['q' => $call->phone_last4]) }}" class="small text-primary">Recording available</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
