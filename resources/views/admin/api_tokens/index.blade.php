@extends('layouts.theme')
@section('title', 'API Keys Management')

@section('content')
    <div class="developer-hub">
        <!-- Header -->
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h1 class="h3 mb-1 text-gray-800 font-weight-bold">API Keys Management</h1>
                <p class="text-muted mb-0">Create and manage access keys for your integrations.</p>
            </div>
            <div class="d-flex gap-2">
                @if(($expiredCount ?? 0) > 0)
                    <form action="{{ route('admin.api-tokens.cleanup-expired') }}" method="POST"
                        onsubmit="return confirm('Delete {{ $expiredCount }} expired token(s)?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger shadow-sm">
                            <i class="fas fa-broom me-2"></i>Cleanup Expired ({{ $expiredCount }})
                        </button>
                    </form>
                @endif
                <a href="{{ route('api.documentation') }}" target="_blank" rel="noopener" class="btn btn-outline-primary shadow-sm">
                    <i class="fas fa-book me-2"></i>Documentation
                </a>
                <a href="{{ route('admin.api-tokens.usage') }}" class="btn btn-outline-info shadow-sm">
                    <i class="fas fa-chart-line me-2"></i>Usage Stats
                </a>
                <a href="{{ route('admin.api-tokens.export') }}" class="btn btn-primary shadow-sm">
                    <i class="fas fa-download me-2"></i>Export CSV
                </a>
            </div>
        </div>

        <!-- Alert Messages -->
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show shadow-sm border-left-danger" role="alert">
                <strong>Error:</strong>
                <ul class="mb-0 mt-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show shadow-sm border-left-danger" role="alert">
                <strong>Error:</strong> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show shadow-sm border-left-success" role="alert">
                <div class="d-flex align-items-center">
                    <div class="icon-circle bg-success text-white me-3"><i class="fas fa-check"></i></div>
                    <div>
                        <strong>Success!</strong> {{ session('success') }}
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <!-- New Token Disclosure -->
        @if(session('token'))
            <div class="card border-warning border-left-warning shadow mb-4">
                <div class="card-body bg-warning bg-opacity-10">
                    <div class="d-flex">
                        <div class="me-3">
                            <i class="fas fa-key fa-2x text-warning"></i>
                        </div>
                        <div class="flex-grow-1">
                            <h5 class="text-gray-900 font-weight-bold">Secret Key Generated</h5>
                            <p class="mb-3">This is the only time we will show you this key. Please store it securely.</p>

                            <div class="input-group mb-2">
                                <span
                                    class="input-group-text bg-white font-weight-bold text-primary">{{ session('token_name') }}</span>
                                <input type="text" id="newToken" class="form-control font-monospace bg-white text-dark"
                                    value="{{ session('token') }}" readonly>
                                <button class="btn btn-dark" type="button" onclick="copyToken(this)">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="row">
            <!-- Generator Card -->
            <div class="col-xl-4 mb-4">
                <div class="card shadow border-0 h-100">
                    <div class="card-header bg-white py-3 border-bottom-0">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-plus-circle me-2"></i>Generate New Key
                        </h6>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('admin.api-tokens.store') }}" method="POST" id="tokenForm">
                            @csrf
                            <div class="mb-4">
                                <label class="form-label small font-weight-bold text-uppercase text-muted">Token
                                    Owner</label>
                                <select name="user_id" class="form-select" required>
                                    <option value="">Select User...</option>
                                    @foreach($users as $user)
                                        <option value="{{ $user->id }}" {{ old('user_id') == $user->id ? 'selected' : '' }}>
                                            {{ $user->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small font-weight-bold text-uppercase text-muted">Friendly
                                    Name</label>
                                <input type="text" name="token_name" class="form-control" placeholder="e.g. Mobile App v2"
                                    value="{{ old('token_name') }}" required>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small font-weight-bold text-uppercase text-muted">Abilities</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" value="*" name="abilities[]"
                                        id="allPerms" checked>
                                    <label class="form-check-label" for="allPerms"><code>*</code> Full Access</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" value="staff" name="abilities[]"
                                        id="abilityStaff">
                                    <label class="form-check-label" for="abilityStaff"><code>staff</code> Staff API (<code>/api/v1/staff/*</code>)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" value="student" name="abilities[]"
                                        id="abilityStudent">
                                    <label class="form-check-label" for="abilityStudent"><code>student</code> Student API (<code>/api/v1/*</code>)</label>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small font-weight-bold text-uppercase text-muted">Expires At (Optional)</label>
                                <input type="date" name="expires_at" class="form-control" value="{{ old('expires_at') }}"
                                    min="{{ now()->addDay()->toDateString() }}">
                            </div>

                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary py-2 font-weight-bold">
                                    Generate Key
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- List Card -->
            <div class="col-xl-8 mb-4">
                <div class="card shadow border-0">
                    <div
                        class="card-header bg-white py-3 border-bottom-0 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-gray-800">Active Keys</h6>
                        <span class="badge bg-light text-primary border">{{ $tokens->count() }} Total</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="border-0 text-uppercase small font-weight-bold text-muted ps-4">Key Name</th>
                                    <th class="border-0 text-uppercase small font-weight-bold text-muted">User</th>
                                    <th class="border-0 text-uppercase small font-weight-bold text-muted">Abilities</th>
                                    <th class="border-0 text-uppercase small font-weight-bold text-muted">Last Used</th>
                                    <th class="border-0 text-uppercase small font-weight-bold text-muted">Status</th>
                                    <th class="border-0 text-uppercase small font-weight-bold text-muted text-end pe-4">
                                        Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($tokens as $token)
                                    <tr>
                                        <td class="ps-4">
                                            <div class="fw-bold text-dark">{{ $token->name }}</div>
                                            <small class="text-muted font-monospace">ID: {{ $token->id }}</small>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="avatar-circle bg-primary text-white me-2 small">
                                                    {{ substr($token->tokenable->name ?? 'U', 0, 1) }}
                                                </div>
                                                <div>{{ $token->tokenable->name ?? 'Unknown' }}</div>
                                            </div>
                                        </td>
                                        <td>
                                            @foreach(($token->abilities ?? ['*']) as $ability)
                                                <span class="badge bg-light text-dark border font-monospace">{{ $ability }}</span>
                                            @endforeach
                                        </td>
                                        <td>
                                            @if($token->last_used_at)
                                                <span class="text-dark"
                                                    title="{{ $token->last_used_at }}">{{ $token->last_used_at->diffForHumans() }}</span>
                                            @else
                                                <span class="text-muted">Never</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($token->expires_at && $token->expires_at->isPast())
                                                <span class="badge bg-danger-subtle text-danger">Expired</span>
                                            @elseif($token->expires_at)
                                                <span class="badge bg-success-subtle text-success" title="Expires {{ $token->expires_at->toDateString() }}">Active</span>
                                            @else
                                                <span class="badge bg-success-subtle text-success">Active</span>
                                            @endif
                                        </td>
                                        <td class="text-end pe-4">
                                            <div class="dropdown">
                                                <button type="button" class="btn btn-light btn-sm" data-bs-toggle="dropdown">
                                                    <i class="fas fa-ellipsis-h"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                                                    <li><a class="dropdown-item" href="{{ route('admin.api-tokens.usage') }}"><i class="fas fa-chart-bar me-2 text-info"></i>Usage</a></li>
                                                    <li><a class="dropdown-item" href="#"
                                                            onclick="regenerateToken({{ $token->id }}, {{ \Illuminate\Support\Js::from($token->name) }}); return false;"><i
                                                                class="fas fa-sync-alt me-2 text-primary"></i>Regenerate</a></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><a class="dropdown-item text-danger" href="#"
                                                            onclick="revokeToken({{ $token->id }}, {{ \Illuminate\Support\Js::from($token->name) }}); return false;"><i
                                                                class="fas fa-trash me-2"></i>Revoke</a></li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted">
                                            <i class="fas fa-key fa-3x mb-3 text-gray-300"></i><br>
                                            No active API keys found.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Revoke & Regenerate Forms -->
    <form id="revokeForm" method="POST" style="display:none">
        @csrf
        @method('DELETE')
    </form>
    <form id="regenerateForm" method="POST" style="display:none">
        @csrf
    </form>

@endsection

@push('styles')
    <style>
        .avatar-circle {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            /* Changed from inline-flex to flex */
            align-items: center;
            justify-content: center;
            font-size: 10px;
            font-weight: bold;
        }

        .bg-success-subtle {
            background-color: #d1e7dd;
        }

        .bg-danger-subtle {
            background-color: #f8d7da;
        }
    </style>
@endpush

@push('scripts')
    <script>
        function copyToken(btn) {
            const copyText = document.getElementById("newToken");
            const showCopied = () => {
                if (!btn) return;
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check text-success"></i>';
                setTimeout(() => { btn.innerHTML = orig; }, 2000);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(copyText.value).then(showCopied);
            } else {
                copyText.select();
                document.execCommand("copy");
                showCopied();
            }
        }

        function regenerateToken(id, name) {
            if (confirm(`Regenerate the key "${name}"? The old key will stop working immediately.`)) {
                const form = document.getElementById('regenerateForm');
                form.action = `/admin/api-tokens/${id}/regenerate`;
                form.submit();
            }
        }

        function revokeToken(id, name) {
            if (confirm(`Are you sure you want to revoke the key "${name}"? This cannot be undone.`)) {
                const form = document.getElementById('revokeForm');
                form.action = `/admin/api-tokens/${id}`;
                form.submit();
            }
        }
    </script>
@endpush