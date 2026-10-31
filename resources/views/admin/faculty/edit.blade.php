@extends('layouts.theme')
@section('title', 'Edit Faculty')

@section('content')
<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Edit Faculty Member</h1>
    <a href="{{ route('admin.faculty.index') }}" class="btn btn-sm btn-secondary shadow-sm">
        <i class="fas fa-arrow-left fa-sm text-white-50"></i> Back to Faculty
    </a>
</div>

@if($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <strong>Error!</strong> Please check the errors below.
        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
            <span aria-hidden="true">&times;</span>
        </button>
        <ul class="mb-0 mt-2">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary">Faculty Information: {{ $faculty->name }}</h6>
    </div>
    <div class="card-body">
        <form action="{{ route('admin.faculty.update', $faculty->id) }}" method="POST">
            @csrf
            @method('PUT')
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="name" class="form-label font-weight-bold">Full Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="name" id="name" required value="{{ old('name', $faculty->name) }}" placeholder="Enter full name">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="email" class="form-label font-weight-bold">Email Address <span class="text-danger">*</span></label>
                    <input type="email" class="form-control" name="email" id="email" required value="{{ old('email', $faculty->email) }}" placeholder="Enter email address">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="password" class="form-label font-weight-bold">Password</label>
                    <input type="password" class="form-control" name="password" id="password" placeholder="Leave blank to keep current password">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="password_confirmation" class="form-label font-weight-bold">Confirm Password</label>
                    <input type="password" class="form-control" name="password_confirmation" id="password_confirmation" placeholder="Confirm password">
                </div>
            </div>

            <hr class="my-4">
            <h5 class="h6 font-weight-bold text-gray-800 mb-3">Profile Details</h5>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="employee_id" class="form-label font-weight-bold">Employee ID</label>
                    <input type="text" class="form-control" name="employee_id" id="employee_id" value="{{ old('employee_id', $faculty->employee_id) }}" placeholder="e.g. EMP-101">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="department" class="form-label font-weight-bold">Department</label>
                    <input type="text" class="form-control" name="department" id="department" list="departmentList" value="{{ old('department', $faculty->department) }}" placeholder="e.g. Computer Science" autocomplete="off">
                    @if(isset($departments) && $departments->isNotEmpty())
                    <datalist id="departmentList">
                        @foreach($departments as $dept)
                            <option value="{{ $dept }}">
                        @endforeach
                    </datalist>
                    @endif
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="phone" class="form-label font-weight-bold">Phone Number</label>
                    <input type="text" class="form-control" name="phone" id="phone" value="{{ old('phone', $faculty->phone) }}" placeholder="e.g. +1234567890">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="biometric_employee_code" class="form-label font-weight-bold">Biometric ID / Employee Code</label>
                    <input type="text" class="form-control" name="biometric_employee_code" id="biometric_employee_code" value="{{ old('biometric_employee_code', $faculty->biometric_employee_code) }}" placeholder="e.g. 9101">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="status" class="form-label font-weight-bold">Employment Status</label>
                    <select class="form-control" name="status" id="status">
                        <option value="active" {{ old('status', $faculty->status) === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ old('status', $faculty->status) === 'inactive' ? 'selected' : '' }}>Inactive / Resigned</option>
                    </select>
                    <small class="text-muted">Setting to "Inactive / Resigned" stops tracking and excludes them from daily & monthly attendance emails.</small>
                </div>
            </div>

            <hr class="my-4">
            <h5 class="h6 font-weight-bold text-gray-800 mb-3">Custom Attendance Timings (Optional)</h5>
            <p class="text-muted small mb-3">Leave these empty to use the default global college timings (09:00 AM - 05:00 PM). If you set a custom time here, it will be used specifically for this faculty member.</p>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="custom_check_in_time" class="form-label font-weight-bold">Custom Check-In Time</label>
                    <input type="time" class="form-control" name="custom_check_in_time" id="custom_check_in_time" value="{{ old('custom_check_in_time', $faculty->custom_check_in_time ? \Carbon\Carbon::parse($faculty->custom_check_in_time)->format('H:i') : '') }}">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="custom_check_out_time" class="form-label font-weight-bold">Custom Check-Out Time</label>
                    <input type="time" class="form-control" name="custom_check_out_time" id="custom_check_out_time" value="{{ old('custom_check_out_time', $faculty->custom_check_out_time ? \Carbon\Carbon::parse($faculty->custom_check_out_time)->format('H:i') : '') }}">
                </div>
            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-primary shadow-sm">
                    <i class="fas fa-save mr-1"></i> Update Faculty Member
                </button>
                <a href="{{ route('admin.faculty.index') }}" class="btn btn-secondary shadow-sm">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>
@endsection
