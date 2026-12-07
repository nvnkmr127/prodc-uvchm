@extends('layouts.theme')
@section('title', 'API Keys Management')

@php
    $activeCount = $tokens->filter(fn ($t) => ! $t->expires_at || $t->expires_at->isFuture())->count();
    $expiredCount = $expiredCount ?? $tokens->filter(fn ($t) => $t->expires_at && $t->expires_at->isPast())->count();
    $recentlyUsedCount = $tokens->filter(fn ($t) => $t->last_used_at && $t->last_used_at->gte(now()->subDays(7)))->count();
@endphp

@section('content')
<div class="container-fluid px-4 py-3 api-tokens-page">
    <!-- Top Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge rounded-pill bg-primary-subtle text-primary fw-semibold px-3 py-2">
                    <i class="fas fa-shield-alt me-1"></i>Sanctum Bearer Auth
                </span>
            </div>
            <h1 class="h3 mb-1 fw-bold text-dark">API Keys Management</h1>
            <p class="text-muted mb-0">Issue, scope, test, rotate, and revoke access tokens for mobile apps and integrations.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($expiredCount > 0)
                <form action="{{ route('admin.api-tokens.cleanup-expired') }}" method="POST"
                    onsubmit="return confirm('Delete {{ $expiredCount }} expired token(s)?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="fas fa-broom me-1"></i>Cleanup Expired ({{ $expiredCount }})
                    </button>
                </form>
            @endif
            <a href="{{ route('api.documentation') }}" target="_blank" rel="noopener" class="btn btn-outline-primary">
                <i class="fas fa-book-open me-1"></i>API Docs
            </a>
            <a href="{{ route('admin.api-tokens.usage') }}" class="btn btn-outline-secondary">
                <i class="fas fa-chart-line me-1"></i>Usage
            </a>
            <a href="{{ route('admin.api-tokens.export') }}" class="btn btn-dark">
                <i class="fas fa-file-csv me-1"></i>Export CSV
            </a>
        </div>
    </div>

    <!-- Alerts -->
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
            <div class="fw-semibold mb-1"><i class="fas fa-exclamation-circle me-2"></i>Please fix the following:</div>
            <ul class="mb-0 ps-3 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
            <i class="fas fa-times-circle me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
            <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- One-Time Generated Token Banner -->
    @if(session('token'))
        <div class="card border-0 shadow-sm mb-4 token-reveal-card">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                    <div>
                        <span class="badge bg-warning text-dark mb-2"><i class="fas fa-exclamation-triangle me-1"></i>Shown Once</span>
                        <h5 class="fw-bold text-white mb-1">API Key Generated: <span class="text-warning">{{ session('token_name') }}</span></h5>
                        <p class="text-white-50 small mb-0">Copy and store this token now. You will not be able to view it again.</p>
                    </div>
                </div>
                <div class="input-group input-group-lg mb-3">
                    <input type="text" id="newToken" class="form-control font-monospace bg-dark text-warning border-secondary"
                        value="{{ session('token') }}" readonly>
                    <button class="btn btn-warning fw-semibold px-4" type="button" onclick="copyToken(this)">
                        <i class="fas fa-copy me-1"></i>Copy Key
                    </button>
                </div>
                <div class="small text-white-50 font-monospace">
                    curl -H "Authorization: Bearer {{ session('token') }}" {{ url('/api/v1/staff/me') }}
                </div>
            </div>
        </div>
    @endif

    <!-- KPI Strip -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100 kpi-card">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">Total Keys</div>
                        <div class="h3 fw-bold mb-0 mt-1">{{ $tokens->count() }}</div>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary"><i class="fas fa-key"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100 kpi-card">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">Active</div>
                        <div class="h3 fw-bold text-success mb-0 mt-1">{{ $activeCount }}</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="fas fa-check-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100 kpi-card">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">Expired</div>
                        <div class="h3 fw-bold text-danger mb-0 mt-1">{{ $expiredCount }}</div>
                    </div>
                    <div class="kpi-icon bg-danger-subtle text-danger"><i class="fas fa-clock"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100 kpi-card">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">Used (7d)</div>
                        <div class="h3 fw-bold text-info mb-0 mt-1">{{ $recentlyUsedCount }}</div>
                    </div>
                    <div class="kpi-icon bg-info-subtle text-info"><i class="fas fa-bolt"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Workspace -->
    <div class="row g-4">
        <!-- Left: Create Token -->
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="m-0 fw-bold text-dark">
                        <i class="fas fa-plus-circle text-primary me-2"></i>Issue New API Key
                    </h6>
                </div>
                <div class="card-body p-4">
                    <form action="{{ route('admin.api-tokens.store') }}" method="POST" id="tokenForm">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-uppercase text-muted">Token Owner</label>
                            <select name="user_id" class="form-select" required>
                                <option value="">Select authorized user...</option>
                                @foreach($users as $user)
                                    <option value="{{ $user->id }}" {{ old('user_id') == $user->id ? 'selected' : '' }}>
                                        {{ $user->name }} ({{ $user->email }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-uppercase text-muted">Key Name</label>
                            <input type="text" name="token_name" class="form-control" placeholder="e.g. Staff App Production"
                                value="{{ old('token_name') }}" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-uppercase text-muted d-block">Token Scopes</label>
                            <div class="d-flex flex-column gap-2">
                                <label class="scope-option border rounded-2 p-2 d-flex align-items-start gap-2 mb-0">
                                    <input class="form-check-input mt-1" type="checkbox" value="*" name="abilities[]" id="allPerms" checked>
                                    <div>
                                        <div class="fw-semibold small"><code>*</code> Full Access</div>
                                        <div class="text-muted" style="font-size: 0.75rem;">Unrestricted access to all permitted endpoints</div>
                                    </div>
                                </label>
                                <label class="scope-option border rounded-2 p-2 d-flex align-items-start gap-2 mb-0">
                                    <input class="form-check-input mt-1 ability-specific" type="checkbox" value="staff" name="abilities[]" id="abilityStaff">
                                    <div>
                                        <div class="fw-semibold small"><code>staff</code> Staff API</div>
                                        <div class="text-muted" style="font-size: 0.75rem;">Access <code>/api/v1/staff/*</code> endpoints</div>
                                    </div>
                                </label>
                                <label class="scope-option border rounded-2 p-2 d-flex align-items-start gap-2 mb-0">
                                    <input class="form-check-input mt-1 ability-specific" type="checkbox" value="student" name="abilities[]" id="abilityStudent">
                                    <div>
                                        <div class="fw-semibold small"><code>student</code> Student API</div>
                                        <div class="text-muted" style="font-size: 0.75rem;">Access <code>/api/v1/*</code> student endpoints</div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-semibold text-uppercase text-muted mb-0">Expiration</label>
                                <div class="btn-group btn-group-sm" role="group">
                                    <button type="button" class="btn btn-outline-secondary py-0 px-2" onclick="setExpiryDays(30)">30d</button>
                                    <button type="button" class="btn btn-outline-secondary py-0 px-2" onclick="setExpiryDays(90)">90d</button>
                                    <button type="button" class="btn btn-outline-secondary py-0 px-2" onclick="setExpiryDays(365)">1y</button>
                                    <button type="button" class="btn btn-outline-secondary py-0 px-2" onclick="setExpiryDays(null)">Never</button>
                                </div>
                            </div>
                            <input type="date" name="expires_at" id="expiresAtInput" class="form-control"
                                value="{{ old('expires_at') }}" min="{{ now()->addDay()->toDateString() }}">
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary py-2 fw-semibold">
                                <i class="fas fa-key me-2"></i>Generate API Key
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right: Token Inventory -->
        <div class="col-xl-8">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h6 class="m-0 fw-bold text-dark">
                            Issued Keys <span class="badge bg-light text-dark border ms-1" id="visibleCount">{{ $tokens->count() }}</span>
                        </h6>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="input-group input-group-sm" style="width: 220px;">
                                <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" id="tokenSearch" class="form-control border-start-0" placeholder="Search key or user...">
                            </div>
                            <select id="statusFilter" class="form-select form-select-sm" style="width: 120px;">
                                <option value="all">All Status</option>
                                <option value="active">Active</option>
                                <option value="expired">Expired</option>
                            </select>
                            <button type="button" id="bulkRevokeBtn" class="btn btn-sm btn-danger d-none" onclick="submitBulkRevoke()">
                                <i class="fas fa-trash me-1"></i>Revoke Selected (<span id="selectedCount">0</span>)
                            </button>
                        </div>
                    </div>
                </div>

                <form id="bulkActionForm" action="{{ route('admin.api-tokens.bulk-action') }}" method="POST">
                    @csrf
                    <input type="hidden" name="action" value="revoke">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="tokensTable">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3" style="width: 36px;">
                                        <input type="checkbox" class="form-check-input" id="selectAllTokens">
                                    </th>
                                    <th class="small text-uppercase text-muted fw-semibold">Key</th>
                                    <th class="small text-uppercase text-muted fw-semibold">Owner</th>
                                    <th class="small text-uppercase text-muted fw-semibold">Abilities</th>
                                    <th class="small text-uppercase text-muted fw-semibold">Last Used</th>
                                    <th class="small text-uppercase text-muted fw-semibold">Status</th>
                                    <th class="small text-uppercase text-muted fw-semibold text-end pe-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($tokens as $token)
                                    @php
                                        $isExpired = $token->expires_at && $token->expires_at->isPast();
                                        $ownerName = $token->tokenable->name ?? 'Unknown';
                                        $ownerEmail = $token->tokenable->email ?? '';
                                    @endphp
                                    <tr class="token-row"
                                        data-search="{{ strtolower($token->name.' '.$ownerName.' '.$ownerEmail) }}"
                                        data-status="{{ $isExpired ? 'expired' : 'active' }}">
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input token-checkbox" name="token_ids[]" value="{{ $token->id }}">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark">{{ $token->name }}</div>
                                            <small class="text-muted font-monospace">#{{ $token->id }} · Created {{ $token->created_at?->format('M d, Y') }}</small>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="avatar-circle bg-primary-subtle text-primary">
                                                    {{ strtoupper(substr($ownerName, 0, 1)) }}
                                                </div>
                                                <div>
                                                    <div class="small fw-semibold text-dark">{{ $ownerName }}</div>
                                                    @if($ownerEmail)
                                                        <div class="text-muted" style="font-size: 0.75rem;">{{ $ownerEmail }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach(($token->abilities ?? ['*']) as $ability)
                                                    <span class="badge bg-light text-dark border font-monospace">{{ $ability }}</span>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td class="small">
                                            @if($token->last_used_at)
                                                <span class="text-dark" title="{{ $token->last_used_at }}">{{ $token->last_used_at->diffForHumans() }}</span>
                                            @else
                                                <span class="text-muted">Never</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($isExpired)
                                                <span class="badge bg-danger-subtle text-danger">Expired</span>
                                            @elseif($token->expires_at)
                                                <span class="badge bg-success-subtle text-success" title="Expires {{ $token->expires_at->toDateString() }}">
                                                    Expires {{ $token->expires_at->format('M d') }}
                                                </span>
                                            @else
                                                <span class="badge bg-success-subtle text-success">Active</span>
                                            @endif
                                        </td>
                                        <td class="text-end pe-3">
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-outline-secondary" title="Test Token"
                                                    onclick="testToken({{ $token->id }})">
                                                    <i class="fas fa-vial"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-primary" title="Regenerate"
                                                    onclick="regenerateToken({{ $token->id }}, {{ \Illuminate\Support\Js::from($token->name) }})">
                                                    <i class="fas fa-sync-alt"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-danger" title="Revoke"
                                                    onclick="revokeToken({{ $token->id }}, {{ \Illuminate\Support\Js::from($token->name) }})">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">
                                            <i class="fas fa-key fa-3x mb-3 opacity-25"></i>
                                            <div class="fw-semibold">No API keys issued yet</div>
                                            <div class="small">Use the form on the left to generate your first key.</div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Hidden Action Forms -->
<form id="revokeForm" method="POST" class="d-none">
    @csrf
    @method('DELETE')
</form>
<form id="regenerateForm" method="POST" class="d-none">
    @csrf
</form>

<!-- Test Token Modal -->
<div class="modal fade" id="testTokenModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-vial text-primary me-2"></i>Token Diagnostics</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <pre id="testTokenResult" class="bg-dark text-light p-3 rounded-2 small mb-0 font-monospace">Loading...</pre>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .token-reveal-card {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    }
    .kpi-card .kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.15rem;
    }
    .avatar-circle {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: 700;
        flex-shrink: 0;
    }
    .scope-option {
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .scope-option:hover {
        border-color: #0d6efd !important;
        background-color: #f8f9fa;
    }
</style>
@endpush

@push('scripts')
<script>
    function copyToken(btn) {
        const copyText = document.getElementById('newToken');
        const showCopied = () => {
            if (!btn) return;
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check me-1"></i>Copied';
            setTimeout(() => { btn.innerHTML = orig; }, 2000);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(copyText.value).then(showCopied);
        } else {
            copyText.select();
            document.execCommand('copy');
            showCopied();
        }
    }

    function setExpiryDays(days) {
        const input = document.getElementById('expiresAtInput');
        if (!days) {
            input.value = '';
            return;
        }
        const date = new Date();
        date.setDate(date.getDate() + days);
        input.value = date.toISOString().split('T')[0];
    }

    function revokeToken(id, name) {
        if (confirm(`Revoke "${name}"? Any client using this key will immediately lose access.`)) {
            const form = document.getElementById('revokeForm');
            form.action = `/admin/api-tokens/${id}`;
            form.submit();
        }
    }

    function regenerateToken(id, name) {
        if (confirm(`Regenerate "${name}"? The current key will be invalidated immediately.`)) {
            const form = document.getElementById('regenerateForm');
            form.action = `/admin/api-tokens/${id}/regenerate`;
            form.submit();
        }
    }

    function testToken(id) {
        const modal = new bootstrap.Modal(document.getElementById('testTokenModal'));
        const output = document.getElementById('testTokenResult');
        output.textContent = 'Checking token...';
        modal.show();

        fetch(`/admin/api-tokens/${id}/test`, { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => { output.textContent = JSON.stringify(data, null, 2); })
            .catch(err => { output.textContent = 'Error: ' + err.message; });
    }

    // Mutually exclusive '*' vs specific scopes
    const allPerms = document.getElementById('allPerms');
    const specificPerms = document.querySelectorAll('.ability-specific');
    allPerms?.addEventListener('change', () => {
        if (allPerms.checked) {
            specificPerms.forEach(cb => { cb.checked = false; });
        }
    });
    specificPerms.forEach(cb => {
        cb.addEventListener('change', () => {
            if (cb.checked && allPerms) {
                allPerms.checked = false;
            }
        });
    });

    // Live search & status filter
    const searchInput = document.getElementById('tokenSearch');
    const statusFilter = document.getElementById('statusFilter');
    const rows = document.querySelectorAll('.token-row');
    const visibleCount = document.getElementById('visibleCount');

    function filterRows() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const status = statusFilter?.value || 'all';
        let shown = 0;

        rows.forEach(row => {
            const matchesText = !q || row.dataset.search.includes(q);
            const matchesStatus = status === 'all' || row.dataset.status === status;
            const visible = matchesText && matchesStatus;
            row.classList.toggle('d-none', !visible);
            if (visible) shown++;
        });

        if (visibleCount) visibleCount.textContent = shown;
    }

    searchInput?.addEventListener('input', filterRows);
    statusFilter?.addEventListener('change', filterRows);

    // Bulk selection
    const selectAll = document.getElementById('selectAllTokens');
    const checkboxes = document.querySelectorAll('.token-checkbox');
    const bulkBtn = document.getElementById('bulkRevokeBtn');
    const selectedCount = document.getElementById('selectedCount');

    function updateBulkState() {
        const count = document.querySelectorAll('.token-checkbox:checked').length;
        if (selectedCount) selectedCount.textContent = count;
        bulkBtn?.classList.toggle('d-none', count === 0);
    }

    selectAll?.addEventListener('change', () => {
        checkboxes.forEach(cb => {
            if (!cb.closest('tr')?.classList.contains('d-none')) {
                cb.checked = selectAll.checked;
            }
        });
        updateBulkState();
    });

    checkboxes.forEach(cb => cb.addEventListener('change', updateBulkState));

    function submitBulkRevoke() {
        const count = document.querySelectorAll('.token-checkbox:checked').length;
        if (count > 0 && confirm(`Revoke ${count} selected API key(s)?`)) {
            document.getElementById('bulkActionForm').submit();
        }
    }
</script>
@endpush
