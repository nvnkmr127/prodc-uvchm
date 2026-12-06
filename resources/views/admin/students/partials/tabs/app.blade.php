<div class="tab-pane fade" id="app" role="tabpanel" aria-labelledby="app-tab">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="mb-0 font-weight-bold">Student Mobile App</h6>
        @can('manage students')
            <form action="{{ route('admin.students.reset-device', $student) }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Reset this student\'s mobile device lock?')">
                    Reset device
                </button>
            </form>
        @endcan
    </div>

    @if(($studentDevices ?? collect())->isEmpty())
        <p class="text-muted">No mobile device registered for this student yet.</p>
    @else
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered mb-0">
                <thead>
                    <tr>
                        <th>Phone</th>
                        <th>App Version</th>
                        <th>Last App Login</th>
                        <th>Notifications</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($studentDevices as $device)
                        <tr>
                            <td>{{ $device->device_name ?? $device->device_id }}</td>
                            <td>{{ $device->app_version ?? '—' }}</td>
                            <td>{{ $device->last_seen_at ? $device->last_seen_at->timezone('Asia/Kolkata')->format('d M Y, H:i') : '—' }}</td>
                            <td>
                                @if($device->notifications_enabled)
                                    <span class="badge badge-success">On</span>
                                @else
                                    <span class="badge badge-secondary">Off</span>
                                @endif
                            </td>
                            <td>
                                @if($device->revoked_at)
                                    <span class="badge badge-danger">Reset</span>
                                @else
                                    <span class="badge badge-success">Active</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h6 class="font-weight-bold mb-2">Linked Parent Accounts</h6>
    @if(($linkedParents ?? collect())->isEmpty())
        <p class="text-muted mb-0">No active parent accounts linked to this student.</p>
    @else
        <ul class="list-group list-group-flush">
            @foreach($linkedParents as $parent)
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span>
                        <strong>{{ $parent->contact_name }}</strong>
                        <small class="text-muted text-capitalize">({{ $parent->relationship }})</small>
                    </span>
                    <span class="badge badge-info">{{ ucfirst($parent->contact_type) }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
