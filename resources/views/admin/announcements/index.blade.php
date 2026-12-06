@extends('layouts.theme')
@section('title', 'Announcements & Push Stats')

@section('content')
<div class="container-fluid">
    <h1 class="h3 mb-4 text-gray-800">Announcements &amp; Push Stats</h1>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($pushStats !== null)
        <div class="row mb-4">
            <div class="col-md-3 mb-2">
                <div class="card border-left-success shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Sent</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $pushStats['sent'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-2">
                <div class="card border-left-info shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Delivered</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $pushStats['delivered'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-2">
                <div class="card border-left-danger shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Failed</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $pushStats['failed'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-2">
                <div class="card border-left-warning shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Notifications Off</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $pushStats['notifications_off_devices'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="card shadow mb-4">
        <div class="card-header py-3 font-weight-bold text-primary">Compose Announcement</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.announcements.store') }}">
                @csrf
                <div class="form-row">
                    <div class="col-md-6 mb-3">
                        <label class="small font-weight-bold">Title</label>
                        <input type="text" name="title" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="small font-weight-bold">Channel</label>
                        <select name="channel" class="form-control form-control-sm">
                            <option value="announcements">Announcements</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="small font-weight-bold">Schedule (optional, IST)</label>
                        <input type="datetime-local" name="send_at" class="form-control form-control-sm">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="small font-weight-bold">Message</label>
                    <textarea name="body" rows="3" class="form-control form-control-sm" required></textarea>
                </div>

                <div class="form-row mb-3">
                    <div class="col-md-12 mb-2">
                        <label class="font-weight-bold small">
                            <input type="checkbox" name="all" value="1"> Everyone (all active students and staff)
                        </label>
                    </div>
                    <div class="col-md-4 mb-2">
                        <label class="small font-weight-bold">Batches</label>
                        <select name="batches[]" multiple class="form-control form-control-sm">
                            @foreach($batches as $batch)
                                <option value="{{ $batch->id }}">{{ $batch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-2">
                        <label class="small font-weight-bold">Courses</label>
                        <select name="courses[]" multiple class="form-control form-control-sm">
                            @foreach($courses as $course)
                                <option value="{{ $course->id }}">{{ $course->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-2">
                        <label class="small font-weight-bold">Staff Roles</label>
                        <select name="roles[]" multiple class="form-control form-control-sm">
                            @foreach($roles as $role)
                                <option value="{{ $role }}">{{ $role }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-sm">Send / Schedule Announcement</button>
            </form>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header py-3 font-weight-bold text-primary">Recent Announcements</div>
        <div class="card-body p-0">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Channel</th>
                        <th>Recipients</th>
                        <th>Status</th>
                        <th>By</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($announcements as $item)
                        <tr>
                            <td>
                                <div class="font-weight-bold">{{ $item->title }}</div>
                                <div class="small text-muted">{{ $item->body }}</div>
                            </td>
                            <td>{{ $item->channel }}</td>
                            <td>{{ $item->recipients_count }}</td>
                            <td>
                                @if($item->sent_at)
                                    Sent {{ $item->sent_at->timezone('Asia/Kolkata')->format('d M Y H:i') }}
                                @elseif($item->send_at)
                                    Scheduled {{ $item->send_at->timezone('Asia/Kolkata')->format('d M Y H:i') }}
                                @else
                                    Pending
                                @endif
                            </td>
                            <td>{{ $item->creator?->name ?? 'System' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No announcements yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
