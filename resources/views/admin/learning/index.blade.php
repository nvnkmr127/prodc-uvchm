@extends('layouts.theme')
@section('title', 'Learning Centre Admin')

@section('content')
<div class="container-fluid">
    <h1 class="h3 mb-4 text-gray-800">Learning Centre</h1>

    <div class="card shadow mb-4">
        <div class="card-header py-3 font-weight-bold text-primary">Create Course</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.learning.courses.store') }}" class="form-row align-items-end">
                @csrf
                <div class="col-md-4 mb-2">
                    <label class="small font-weight-bold">Title</label>
                    <input type="text" name="title" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold">Price (₹)</label>
                    <input type="number" step="0.01" name="price" value="999" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold">Validity (days)</label>
                    <input type="number" name="validity_days" value="365" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 mb-2">
                    <button type="submit" class="btn btn-primary btn-sm btn-block">Create</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-body p-0">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Price</th>
                        <th>Modules</th>
                        <th>Enrolled</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($courses as $course)
                        <tr>
                            <td><a href="{{ route('admin.learning.show', $course) }}" class="font-weight-bold">{{ $course->title }}</a></td>
                            <td>₹{{ number_format($course->price, 0) }}</td>
                            <td>{{ $course->modules_count }}</td>
                            <td>{{ $course->enrollments_count }}</td>
                            <td>
                                <span class="badge badge-{{ $course->is_published ? 'success' : 'secondary' }}">
                                    {{ $course->is_published ? 'Published' : 'Draft' }}
                                </span>
                            </td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('admin.learning.courses.publish', $course) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                        {{ $course->is_published ? 'Unpublish' : 'Publish' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No courses yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
