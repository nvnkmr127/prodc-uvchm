@php
    $entityCalls = \App\Models\CallLog::query()
        ->whereHas('links', fn ($q) => $q->where('linkable_type', $linkableType)->where('linkable_id', $linkableId))
        ->with(['user:id,name', 'followUp'])
        ->orderByDesc('started_at')
        ->limit(25)
        ->get();
@endphp

@if($entityCalls->isNotEmpty())
    <div class="mt-3 pt-2 border-top">
        <h6 class="font-weight-bold text-primary small mb-2">
            <i class="fas fa-phone mr-1"></i> Synced Calls ({{ $entityCalls->count() }})
        </h6>
        <ul class="list-unstyled mb-0">
            @foreach($entityCalls as $call)
                <li class="mb-2 p-2 rounded bg-light border small">
                    <div class="d-flex justify-content-between">
                        <strong>{{ ucfirst($call->direction) }}{{ $call->direction === 'incoming' && $call->duration_seconds === 0 ? ' (Missed)' : '' }} · ***{{ $call->phone_last4 ?? '????' }}</strong>
                        <span class="text-muted">{{ $call->started_at->timezone('Asia/Kolkata')->format('d M, h:i A') }} · {{ $call->duration_seconds }}s</span>
                    </div>
                    <div class="text-muted">{{ $call->user->name ?? 'Staff' }}@if($call->followUp) — {{ $call->followUp->notes }}@endif</div>
                </li>
            @endforeach
        </ul>
    </div>
@endif
