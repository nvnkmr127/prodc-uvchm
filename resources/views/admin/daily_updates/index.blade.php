@extends('layouts.app')

@section('title', 'Daily Updates')

@section('content')
<div class="container py-4">
    <h1 class="h4 mb-3">Daily Updates &amp; Homework</h1>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-header font-weight-bold">Post Daily Update</div>
        <div class="card-body">
            <form action="{{ route('admin.daily-updates.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="batch_id">Batch</label>
                        <select id="batch_id" name="batch_id" class="form-control" required>
                            @foreach($batches as $batch)
                                <option value="{{ $batch->id }}">{{ $batch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="subject_id">Subject (optional)</label>
                        <select id="subject_id" name="subject_id" class="form-control">
                            <option value="">— General —</option>
                            @foreach($subjects as $subject)
                                <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="title">Title</label>
                    <input type="text" id="title" name="title" class="form-control" required maxlength="200">
                </div>
                <div class="form-group">
                    <label for="body">Message</label>
                    <textarea id="body" name="body" class="form-control" rows="4" required></textarea>
                </div>
                <div class="form-group">
                    <label for="attachments">Attachments (optional, R2)</label>
                    <input type="file" id="attachments" name="attachments[]" class="form-control-file" multiple>
                </div>
                <button type="submit" class="btn btn-primary">Post Update</button>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header font-weight-bold">Recent Updates</div>
        <div class="list-group list-group-flush">
            @forelse($updates as $update)
                <div class="list-group-item">
                    <div class="d-flex justify-content-between">
                        <strong>{{ $update->title }}</strong>
                        <small class="text-muted">{{ $update->published_at?->timezone('Asia/Kolkata')->format('d M Y, H:i') }}</small>
                    </div>
                    <div class="small text-muted mb-1">
                        {{ $update->batch?->name }} @if($update->subject) · {{ $update->subject->name }} @endif · By {{ $update->faculty?->name }}
                    </div>
                    <p class="mb-0">{{ $update->body }}</p>
                </div>
            @empty
                <div class="list-group-item text-muted">No daily updates posted yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
