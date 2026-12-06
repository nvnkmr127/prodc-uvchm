@extends('layouts.theme')
@section('title', 'Call Logs')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0 text-gray-800">Call Logs</h1>
    </div>

    <div class="row mb-4">
        <div class="col-md-3 mb-2">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Calls</div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $kpis['total'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-2">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Answered</div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $kpis['answered'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-2">
            <div class="card border-left-danger shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Missed</div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $kpis['missed'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-2">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Answer Rate</div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                        {{ $kpis['answer_rate'] !== null ? $kpis['answer_rate'].'%' : '—' }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.calls.index') }}" class="form-row align-items-end">
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold">Range</label>
                    <select name="range" class="form-control form-control-sm">
                        @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'all' => 'All time'] as $val => $label)
                            <option value="{{ $val }}" {{ ($filters['range'] ?? '7d') === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold">Status</label>
                    <select name="status" class="form-control form-control-sm">
                        @foreach(['all' => 'All', 'outgoing' => 'Outgoing', 'incoming' => 'Incoming', 'answered' => 'Answered', 'missed' => 'Missed', 'no_answer' => 'No Answer'] as $val => $label)
                            <option value="{{ $val }}" {{ ($filters['status'] ?? 'all') === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="small font-weight-bold">Staff</label>
                    <select name="staff_id" class="form-control form-control-sm">
                        <option value="">All staff</option>
                        @foreach($staffList as $staff)
                            <option value="{{ $staff->id }}" {{ (string) ($filters['staff_id'] ?? '') === (string) $staff->id ? 'selected' : '' }}>{{ $staff->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="small font-weight-bold">Search</label>
                    <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Last 4 digits or staff..." class="form-control form-control-sm">
                </div>
                <div class="col-md-2 mb-2">
                    <button type="submit" class="btn btn-primary btn-sm btn-block">Filter</button>
                </div>
            </form>
        </div>
    </div>

    @forelse($groupedCalls as $day => $dayCalls)
        <div class="card shadow mb-3">
            <div class="card-header py-2 font-weight-bold text-primary">
                {{ \Carbon\Carbon::parse($day)->format('D, d M Y') }}
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Time</th>
                                <th>Staff</th>
                                <th>Direction</th>
                                <th>Number</th>
                                <th>Duration</th>
                                <th>Linked Students</th>
                                <th>Note / Recording</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($dayCalls as $call)
                                <tr>
                                    <td>{{ $call->started_at->timezone('Asia/Kolkata')->format('h:i A') }}</td>
                                    <td>{{ $call->user->name ?? '—' }}</td>
                                    <td>
                                        <span class="badge badge-{{ $call->direction === 'incoming' && $call->duration_seconds === 0 ? 'danger' : ($call->direction === 'outgoing' ? 'primary' : 'info') }}">
                                            {{ ucfirst($call->direction) }}{{ $call->direction === 'incoming' && $call->duration_seconds === 0 ? ' (Missed)' : '' }}
                                        </span>
                                    </td>
                                    <td>***{{ $call->phone_last4 ?? '????' }}</td>
                                    <td>{{ $call->duration_seconds }}s</td>
                                    <td>
                                        @foreach($call->links->pluck('student')->filter()->unique('id') as $linkedStudent)
                                            <a href="{{ route('admin.students.show', $linkedStudent) }}" class="badge badge-light border">{{ $linkedStudent->name }}</a>
                                        @endforeach
                                    </td>
                                    <td>
                                        @if($call->followUp)
                                            <div class="small text-dark">{{ $call->followUp->notes }}</div>
                                        @endif
                                        @if($call->recording && ((int) $call->user_id === (int) auth()->id() || auth()->user()?->can('listen call recordings')))
                                            <button type="button" class="btn btn-outline-secondary btn-xs mt-1 js-play-recording" data-url="{{ route('admin.calls.recording', $call) }}">
                                                <i class="fas fa-play mr-1"></i> Play
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @empty
        <div class="card shadow">
            <div class="card-body text-muted text-center">No call logs found for this filter.</div>
        </div>
    @endforelse

    <div class="mt-3">{{ $calls->links() }}</div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.js-play-recording');
    if (!btn) return;
    const res = await fetch(btn.dataset.url, { headers: { 'Accept': 'application/json' } });
    const json = await res.json();
    if (!res.ok || !json.url) {
        alert(json.error || 'Unable to load recording.');
        return;
    }
    const audio = document.createElement('audio');
    audio.controls = true;
    audio.controlsList = 'nodownload';
    audio.src = json.url;
    audio.autoplay = true;
    btn.replaceWith(audio);
});
</script>
@endpush
