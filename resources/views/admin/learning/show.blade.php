@extends('layouts.theme')
@section('title', $course->title)

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="{{ route('admin.learning.index') }}" class="small">&larr; All Courses</a>
            <h1 class="h3 mb-0 text-gray-800">{{ $course->title }}</h1>
        </div>
        <form method="POST" action="{{ route('admin.learning.courses.publish', $course) }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-{{ $course->is_published ? 'warning' : 'success' }}">
                {{ $course->is_published ? 'Unpublish' : 'Publish Course' }}
            </button>
        </form>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-2 font-weight-bold text-primary">Add Module</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.learning.modules.store', $course) }}" class="form-inline">
                @csrf
                <input type="text" name="title" placeholder="Module title" class="form-control form-control-sm mr-2" required>
                <button type="submit" class="btn btn-primary btn-sm">Add Module</button>
            </form>
        </div>
    </div>

    @foreach($course->modules as $module)
        <div class="card shadow mb-3">
            <div class="card-header py-2 font-weight-bold">{{ $module->position }}. {{ $module->title }}</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.learning.lessons.store', $module) }}" enctype="multipart/form-data" class="form-row align-items-end mb-3">
                    @csrf
                    <div class="col-md-3 mb-2">
                        <input type="text" name="title" placeholder="Lesson title" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-2 mb-2">
                        <select name="type" class="form-control form-control-sm">
                            <option value="video">Video</option>
                            <option value="audio">Audio</option>
                            <option value="textbook">Textbook (PDF)</option>
                        </select>
                    </div>
                    <div class="col-md-2 mb-2">
                        <input type="number" name="duration_seconds" placeholder="Duration (s)" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3 mb-2">
                        <input type="file" name="file" class="form-control-file form-control-sm">
                    </div>
                    <div class="col-md-2 mb-2">
                        <div class="form-check mb-1">
                            <input type="checkbox" name="is_free_preview" value="1" class="form-check-input" id="fp-{{ $module->id }}">
                            <label class="form-check-label small" for="fp-{{ $module->id }}">Free preview</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block">Add Lesson</button>
                    </div>
                </form>

                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Lesson</th>
                            <th>Type</th>
                            <th>Preview</th>
                            <th>Packaging</th>
                            <th>R2 Prefix</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($module->lessons as $lesson)
                            <tr>
                                <td>{{ $lesson->position }}</td>
                                <td>{{ $lesson->title }}</td>
                                <td>{{ ucfirst($lesson->type) }}</td>
                                <td>{{ $lesson->is_free_preview ? 'Yes' : 'No' }}</td>
                                <td>
                                    <span class="badge badge-{{ $lesson->packaging_status === 'ready' ? 'success' : 'warning' }}">
                                        {{ ucfirst($lesson->packaging_status) }}
                                    </span>
                                </td>
                                <td class="small text-muted">{{ $lesson->r2_prefix ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>
@endsection
