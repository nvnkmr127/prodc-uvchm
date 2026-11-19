@extends('layouts.theme')

@section('title', 'Student Data Intelligence Report')

@section('content')
<div class="container-fluid student-report-page">
    <!-- Header Section (Hidden in Print) -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4 d-print-none">
        <div>
            <h1 class="h3 mb-1 text-gray-800 font-weight-bold">Student Data Intelligence</h1>
            <p class="text-muted small mb-0">Comprehensive reporting with financial, academic, and mentor insights</p>
        </div>
        <div class="d-flex">
            <button type="button" class="btn btn-sm btn-outline-primary shadow-sm mr-2" data-toggle="modal" data-target="#customisePrintModal">
                <i class="fas fa-sliders-h fa-sm mr-1"></i> Customise Print
            </button>
            <button type="button" onclick="triggerPrint()" class="btn btn-sm btn-primary shadow-sm mr-2">
                <i class="fas fa-print fa-sm mr-1"></i> Print Report
            </button>
            <a href="{{ route('admin.reports.students.export', request()->all()) }}" class="btn btn-sm btn-success shadow-sm">
                <i class="fas fa-file-excel fa-sm mr-1"></i> Export Excel/CSV
            </a>
        </div>
    </div>

    <!-- Quick Stats Summary Row (Hidden in Print) -->
    <div class="row mb-4 d-print-none">
        @php
            $totalStudents = $paginatedResults->total();
            $selectedMentor = null;
            if (request('mentor_id') && request('mentor_id') !== 'unassigned') {
                $selectedMentor = $mentors->firstWhere('id', request('mentor_id'));
            }
        @endphp
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow-sm h-100 py-2 border-0 stats-card">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xxs font-weight-bold text-primary text-uppercase mb-1">Filtered Students</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($totalStudents) }}</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-graduate fa-2x text-gray-200"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow-sm h-100 py-2 border-0 stats-card">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xxs font-weight-bold text-info text-uppercase mb-1">Active Programs</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $courses->count() }} Courses</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-book fa-2x text-gray-200"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow-sm h-100 py-2 border-0 stats-card">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xxs font-weight-bold text-warning text-uppercase mb-1">Internship Flag</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">{{ request('is_internship') ? 'Enabled' : 'Disabled' }}</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-briefcase fa-2x text-gray-200"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow-sm h-100 py-2 border-0 stats-card">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xxs font-weight-bold text-success text-uppercase mb-1">Mentor Filter</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800 text-truncate" style="max-width: 170px;" title="{{ request('mentor_id') === 'unassigned' ? 'Unassigned' : ($selectedMentor ? $selectedMentor->name : 'All Mentors') }}">
                                {{ request('mentor_id') === 'unassigned' ? 'Unassigned' : ($selectedMentor ? $selectedMentor->name : 'All Mentors') }}
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-tie fa-2x text-gray-200"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Search & Filters Toolset (Hidden in Print) -->
    <div class="card shadow mb-4 border-0 d-print-none">
        <div class="card-header py-3 bg-white border-bottom-0">
            <h6 class="m-0 font-weight-bold text-dark">Data Filter Console</h6>
        </div>
        <div class="card-body bg-light border-top border-bottom">
            <form action="{{ route('admin.reports.students.index') }}" method="GET" id="filterForm">
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <label class="small text-muted font-weight-bold">Course</label>
                        <select name="course_id" class="form-control select2" onchange="this.form.submit()">
                            <option value="">All Courses</option>
                            @foreach($courses as $course)
                                <option value="{{ $course->id }}" {{ request('course_id') == $course->id ? 'selected' : '' }}>{{ $course->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="small text-muted font-weight-bold">Batch</label>
                        <select name="batch_id" class="form-control select2" onchange="this.form.submit()">
                            <option value="">All Batches</option>
                            @foreach($batches as $batch)
                                <option value="{{ $batch->id }}" {{ request('batch_id') == $batch->id ? 'selected' : '' }}>{{ $batch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="small text-muted font-weight-bold">Mentor</label>
                        <select name="mentor_id" id="mentorFilterSelect" class="form-control select2" onchange="this.form.submit()">
                            <option value="">All Mentors</option>
                            <option value="unassigned" {{ request('mentor_id') === 'unassigned' ? 'selected' : '' }}>Without Mentor (Unassigned)</option>
                            @foreach($mentors as $mentor)
                                <option value="{{ $mentor->id }}" {{ request('mentor_id') == $mentor->id ? 'selected' : '' }}>{{ $mentor->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label class="small text-muted font-weight-bold">Rows per Page</label>
                        <select name="per_page" class="form-control" onchange="this.form.submit()">
                            @foreach([10, 25, 50, 100, 250, 500] as $size)
                                <option value="{{ $size }}" {{ request('per_page', 25) == $size ? 'selected' : '' }}>{{ $size }} rows</option>
                            @endforeach
                            <option value="all" {{ request('per_page') === 'all' ? 'selected' : '' }}>All Students</option>
                        </select>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label class="small text-muted font-weight-bold">Internship Only</label>
                        <div class="custom-control custom-switch mt-2">
                            <input type="checkbox" name="is_internship" value="1" class="custom-control-input" id="internshipToggle" {{ request('is_internship') ? 'checked' : '' }} onchange="this.form.submit()">
                            <label class="custom-control-label font-weight-bold text-primary" for="internshipToggle">Enable Filter</label>
                        </div>
                    </div>
                    <div class="col-12 mb-2">
                        <label class="small text-muted font-weight-bold">Global Search</label>
                        <div class="input-group">
                            <input type="text" name="search" class="form-control" placeholder="Name, Enrollment, Mobile, Village..." value="{{ request('search') }}">
                            <div class="input-group-append">
                                <button class="btn btn-primary" type="submit">
                                    <i class="fas fa-search fa-sm"></i> Filter
                                </button>
                                <a href="{{ route('admin.reports.students.index') }}" class="btn btn-outline-secondary" title="Reset Filters">
                                    <i class="fas fa-sync-alt fa-sm"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Printable Header Banner (Only visible in Print or in Live Preview) -->
    <div class="print-header-banner mb-3">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-2">
            <div>
                <h4 class="font-weight-bold text-dark mb-0 print-title-text">{{ setting('app_name', 'Student Report') }}</h4>
                <div class="small text-muted mt-1 print-meta-text">
                    <span class="print-mentor-wrapper mr-3"><strong>Mentor:</strong> <span class="print-mentor-val">{{ $selectedMentor ? $selectedMentor->name : (request('mentor_id') === 'unassigned' ? 'Unassigned' : 'All Mentors') }}</span></span>
                    <span class="print-course-batch-wrapper mr-3">
                        @if(request('course_id') && ($c = $courses->firstWhere('id', request('course_id'))))
                            <strong>Course:</strong> {{ $c->name }}
                        @endif
                        @if(request('batch_id') && ($b = $batches->firstWhere('id', request('batch_id'))))
                            <strong>Batch:</strong> {{ $b->name }}
                        @endif
                    </span>
                    <span class="print-date-wrapper"><strong>Date:</strong> <span class="print-date-val">{{ now()->format('d M Y, h:i A') }}</span></span>
                </div>
            </div>
            <div class="text-right">
                <span class="badge badge-light border text-dark font-weight-bold px-2 py-1">Total: {{ number_format($paginatedResults->total()) }} Students</span>
            </div>
        </div>
    </div>

    <!-- Enhanced Data Table -->
    <div class="card shadow mb-4 border-0 report-card">
        <div class="card-header py-3 bg-white d-flex justify-content-between align-items-center d-print-none">
            <h6 class="m-0 font-weight-bold text-primary">Student Dataset</h6>
            <div class="d-flex align-items-center">
                <button type="button" class="btn btn-sm btn-outline-secondary mr-3" data-toggle="modal" data-target="#customisePrintModal">
                    <i class="fas fa-columns fa-sm mr-1"></i> Columns & Print
                </button>
                <span class="small font-weight-bold text-muted">Showing {{ $paginatedResults->firstItem() ?: 0 }} to {{ $paginatedResults->lastItem() ?: 0 }} of {{ $paginatedResults->total() }} records</span>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-items-center mb-0 report-table" id="studentReportTable">
                    <thead class="bg-gray-100">
                        <tr id="tableHeaderRow">
                            <th class="px-3 py-3 text-uppercase text-xxs font-weight-bolder opacity-7 col-cell" data-col-id="id">#</th>
                            <th class="px-3 py-3 text-uppercase text-xxs font-weight-bolder opacity-7 col-cell" data-col-id="identification">Identification</th>
                            <th class="py-3 text-uppercase text-xxs font-weight-bolder opacity-7 col-cell" data-col-id="contact">Contact & Family</th>
                            <th class="py-3 text-uppercase text-xxs font-weight-bolder opacity-7 col-cell" data-col-id="academic">Academic Path</th>
                            <th class="py-3 text-uppercase text-xxs font-weight-bolder opacity-7 col-cell" data-col-id="mentor">Mentor</th>
                            <th class="py-3 text-uppercase text-xxs font-weight-bolder opacity-7 col-cell" data-col-id="location">Location</th>
                            <th class="py-3 text-uppercase text-xxs font-weight-bolder opacity-7 text-right col-cell" data-col-id="fees">Fee Summary</th>
                            <th class="py-3 text-uppercase text-xxs font-weight-bolder opacity-7 text-center col-cell" data-col-id="status">Status</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        @forelse($paginatedResults as $index => $student)
                            @php
                                $financials = $student->getFinancialSummary();
                            @endphp
                            <tr class="student-row">
                                <td class="px-3 text-muted text-xxs col-cell" data-col-id="id">
                                    {{ ($paginatedResults->currentPage() - 1) * $paginatedResults->perPage() + $index + 1 }}
                                </td>
                                <td class="px-3 col-cell" data-col-id="identification">
                                    <div class="d-flex flex-column">
                                        <span class="text-dark font-weight-bold mb-0 student-name">{{ $student->name }}</span>
                                        <span class="text-xxs text-primary font-weight-bold">{{ $student->enrollment_number ?: 'NO ENROLLMENT' }}</span>
                                        <span class="text-xxs text-muted d-print-none">ID: #{{ $student->id }}</span>
                                    </div>
                                </td>
                                <td class="col-cell" data-col-id="contact">
                                    <div class="d-flex flex-column">
                                        <span class="small font-weight-bold text-dark"><i class="fas fa-phone-alt mr-1 text-muted d-print-none"></i> {{ $student->student_mobile }}</span>
                                        @if($student->email)
                                            <span class="small text-muted mb-1"><i class="fas fa-envelope mr-1 text-muted d-print-none"></i> {{ $student->email }}</span>
                                        @endif
                                        <div class="border-top pt-1 mt-1">
                                            <span class="text-xxs font-weight-bold text-uppercase text-muted">Father:</span>
                                            <span class="small">{{ $student->father_name ?: 'N/A' }}</span>
                                            @if($student->father_mobile)
                                                <span class="text-xxs text-muted d-block">{{ $student->father_mobile }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="col-cell" data-col-id="academic">
                                    <div class="d-flex flex-column">
                                        <span class="small font-weight-bold text-dark">{{ $student->course_name }}</span>
                                        <span class="small text-primary mb-1">{{ $student->batch_name }}</span>
                                        @if($student->batch && $student->batch->is_on_internship)
                                            <span class="badge badge-warning-soft text-warning small px-2 py-0" style="font-size: 0.6rem; width: fit-content;">INTERNSHIP</span>
                                        @endif
                                        <span class="text-xxs text-muted mt-1">Adm: {{ $student->admission_date ? $student->admission_date->format('d M, Y') : 'N/A' }}</span>
                                    </div>
                                </td>
                                <td class="col-cell" data-col-id="mentor">
                                    @if($student->mentor)
                                        <div class="d-flex flex-column">
                                            <span class="small font-weight-bold text-dark"><i class="fas fa-user-tie text-primary mr-1 d-print-none"></i>{{ $student->mentor->name }}</span>
                                        </div>
                                    @else
                                        <span class="badge badge-light text-muted border px-2 py-1 font-weight-normal">Unassigned</span>
                                    @endif
                                </td>
                                <td class="col-cell" data-col-id="location">
                                    <div class="d-flex flex-column">
                                        <span class="small"><i class="fas fa-map-marker-alt text-danger opacity-5 mr-1 d-print-none"></i> {{ $student->village ?: 'N/A' }}</span>
                                        <span class="text-xxs text-muted">Source: {{ $student->source ?: 'Direct' }}</span>
                                    </div>
                                </td>
                                <td class="text-right col-cell" data-col-id="fees">
                                    <div class="d-flex flex-column align-items-end">
                                        <span class="small font-weight-bold text-dark">Total: {{ number_format($financials['total_fees'], 2) }}</span>
                                        <span class="small text-success">Paid: {{ number_format($financials['total_paid'], 2) }}</span>
                                        <span class="small font-weight-bold {{ $financials['total_outstanding'] > 0 ? 'text-danger' : 'text-muted' }}">
                                            Due: {{ number_format($financials['total_outstanding'], 2) }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-center col-cell" data-col-id="status">
                                    <span class="badge badge-pill {{ $student->status == 'active' ? 'badge-success-soft text-success' : 'badge-secondary-soft text-secondary' }} px-3">
                                        {{ ucfirst($student->status) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5">
                                    <div class="text-muted">
                                        <i class="fas fa-folder-open fa-3x mb-3 opacity-3"></i>
                                        <p class="h5">No student records found matching your criteria</p>
                                        <a href="{{ route('admin.reports.students.index') }}" class="btn btn-sm btn-primary">Clear All Filters</a>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center d-print-none">
            <div class="d-flex align-items-center mb-2 mb-md-0">
                <span class="small text-muted mr-2 font-weight-bold">Rows per page:</span>
                <select class="form-control form-control-sm" style="width: auto;" onchange="const u = new URL(window.location.href); u.searchParams.set('per_page', this.value); u.searchParams.delete('page'); window.location.href = u.toString();">
                    @foreach([10, 25, 50, 100, 250, 500] as $size)
                        <option value="{{ $size }}" {{ request('per_page', 25) == $size ? 'selected' : '' }}>{{ $size }}</option>
                    @endforeach
                    <option value="all" {{ request('per_page') === 'all' ? 'selected' : '' }}>All Students</option>
                </select>
                @if(request('per_page') !== 'all' && $paginatedResults->total() > $paginatedResults->count())
                    <a href="{{ request()->fullUrlWithQuery(['per_page' => 'all', 'page' => null]) }}" class="btn btn-xs btn-outline-primary ml-2">
                        <i class="fas fa-expand-arrows-alt mr-1"></i> Show All for Print
                    </a>
                @endif
            </div>
            <div>
                {{ $paginatedResults->links() }}
            </div>
        </div>
    </div>
</div>

<!-- Customise Print Modal -->
<div class="modal fade" id="customisePrintModal" tabindex="-1" role="dialog" aria-labelledby="customisePrintModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title font-weight-bold" id="customisePrintModalLabel">
                    <i class="fas fa-print mr-2"></i> Customise A4 Print & Columns
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-4">
                <div class="row">
                    <!-- Left Column: Controls -->
                    <div class="col-lg-5 border-right pr-lg-4">
                        <!-- Column Selection & Ordering -->
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="font-weight-bold text-dark mb-0">
                                <i class="fas fa-columns text-primary mr-1"></i> Visible Columns & Order
                            </label>
                            <div>
                                <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2" id="btnSelectAllCols">Select All</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2" id="btnDeselectAllCols">Deselect All</button>
                                <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" id="btnResetCols">Reset Default</button>
                            </div>
                        </div>
                        <p class="text-muted small mb-3">Check columns to display. Use <i class="fas fa-arrow-up text-muted"></i> <i class="fas fa-arrow-down text-muted"></i> to rearrange order.</p>

                        <div class="list-group mb-4 shadow-sm" id="columnConfigList">
                            <!-- Items populated by JS -->
                        </div>

                        <!-- Page Layout Controls -->
                        <h6 class="font-weight-bold text-dark border-bottom pb-2 mb-3">
                            <i class="fas fa-file-alt text-primary mr-1"></i> A4 Layout & Typography
                        </h6>
                        <div class="form-row">
                            <div class="form-group col-6">
                                <label class="small font-weight-bold text-muted">Orientation</label>
                                <select class="form-control form-control-sm" id="printOrientation">
                                    <option value="portrait" selected>A4 Portrait</option>
                                    <option value="landscape">A4 Landscape</option>
                                </select>
                            </div>
                            <div class="form-group col-6">
                                <label class="small font-weight-bold text-muted">Paper Size</label>
                                <select class="form-control form-control-sm" id="printPaperSize" disabled>
                                    <option value="A4" selected>A4 (210 x 297 mm)</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-6">
                                <label class="small font-weight-bold text-muted">Margins</label>
                                <select class="form-control form-control-sm" id="printMargins">
                                    <option value="default" selected>Default (12mm)</option>
                                    <option value="narrow">Narrow (6mm)</option>
                                    <option value="custom">Custom</option>
                                </select>
                            </div>
                            <div class="form-group col-6" id="customMarginGroup" style="display: none;">
                                <label class="small font-weight-bold text-muted">Custom Margin (mm)</label>
                                <input type="number" class="form-control form-control-sm" id="customMarginInput" min="2" max="25" value="8">
                            </div>
                            <div class="form-group col-6" id="fontSizeGroup">
                                <label class="small font-weight-bold text-muted">Font Size</label>
                                <select class="form-control form-control-sm" id="printFontSize">
                                    <option value="small">Small (9pt)</option>
                                    <option value="medium" selected>Medium (10.5pt)</option>
                                    <option value="large">Large (12pt)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Optional Header Metadata -->
                        <h6 class="font-weight-bold text-dark border-bottom pb-2 mb-3">
                            <i class="fas fa-heading text-primary mr-1"></i> Header Information
                        </h6>
                        <div class="form-group mb-2">
                            <label class="small font-weight-bold text-muted">Report Title</label>
                            <input type="text" class="form-control form-control-sm" id="printReportTitle" value="Student Data Intelligence Report">
                        </div>
                        <div class="custom-control custom-checkbox mb-2">
                            <input type="checkbox" class="custom-control-input" id="printShowMentor" checked>
                            <label class="custom-control-label small font-weight-bold" for="printShowMentor">Include Mentor Name in Header</label>
                        </div>
                        <div class="custom-control custom-checkbox mb-3">
                            <input type="checkbox" class="custom-control-input" id="printShowDate" checked>
                            <label class="custom-control-label small font-weight-bold" for="printShowDate">Include Print Date & Time in Header</label>
                        </div>
                    </div>

                    <!-- Right Column: Live Print Preview -->
                    <div class="col-lg-7 pl-lg-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="font-weight-bold text-dark">
                                <i class="fas fa-eye text-primary mr-1"></i> Live A4 Print Preview
                            </span>
                            <span class="badge badge-secondary" id="previewOrientationBadge">A4 Portrait</span>
                        </div>
                        <div class="preview-stage-container border rounded bg-light p-3" style="max-height: 540px; overflow: auto;">
                            <div id="printPreviewSheet" class="preview-sheet shadow bg-white p-3">
                                <!-- Live preview clone rendered here -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary mr-auto" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" onclick="exportConfiguredExcel()">
                    <i class="fas fa-file-excel mr-1"></i> Export Custom Excel
                </button>
                <button type="button" class="btn btn-primary" onclick="executeConfiguredPrint()">
                    <i class="fas fa-print mr-1"></i> Print Now
                </button>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style id="dynamicPrintStyles">
    .stats-card { transition: transform 0.2s; cursor: default; }
    .stats-card:hover { transform: translateY(-3px); }
    .text-xxs { font-size: 0.65rem; line-height: 1.2; }
    .btn-xs { font-size: 0.72rem; padding: 2px 6px; }
    .badge-success-soft { background-color: #e6f9f0; color: #1cc88a; }
    .badge-secondary-soft { background-color: #f4f5f7; color: #858796; }
    .badge-warning-soft { background-color: #fffbf0; color: #f6c23e; border: 1px solid #ffeeba; }
    
    .table thead th {
        background-color: #f8f9fc;
        border-bottom: 2px solid #e3e6f0;
    }
    
    .table td {
        vertical-align: middle;
        padding: 0.65rem 0.75rem;
    }

    .custom-switch .custom-control-label::before {
        height: 1.5rem;
        width: 2.75rem;
        border-radius: 1rem;
    }
    .custom-switch .custom-control-label::after {
        width: calc(1.5rem - 4px);
        height: calc(1.5rem - 4px);
        border-radius: 1rem;
    }
    .custom-switch .custom-control-input:checked ~ .custom-control-label::after {
        transform: translateX(1.25rem);
    }

    /* Print Header Banner defaults to hidden on screen */
    .print-header-banner {
        display: none;
    }

    /* Preview Sheet styling */
    .preview-sheet {
        min-height: 480px;
        transition: all 0.2s ease;
        margin: 0 auto;
        font-family: inherit;
    }
    .preview-sheet.portrait {
        width: 100%;
        max-width: 540px;
    }
    .preview-sheet.landscape {
        width: 100%;
        max-width: 100%;
    }
    .preview-sheet table {
        width: 100%;
        border-collapse: collapse;
    }
    .preview-sheet table th, .preview-sheet table td {
        border: 1px solid #dee2e6;
        padding: 4px 6px;
        vertical-align: top;
        font-size: 0.82rem;
    }

    /* A4 Print Styles */
    @page {
        size: A4 portrait;
        margin: 12mm;
    }

    @media print {
        /* Hide all admin shell UI and non-report elements */
        #wrapper #accordionSidebar,
        .navbar,
        #content-wrapper > footer,
        .scroll-to-top,
        .d-print-none,
        .modal,
        .modal-backdrop,
        .card-footer,
        .card-header,
        #filterForm,
        .stats-card,
        .row.mb-4:has(.stats-card) {
            display: none !important;
        }

        /* Full width report layout without margins/borders */
        html, body {
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            color: #000 !important;
            font-size: 10pt;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        #wrapper, #content-wrapper, #content, .container-fluid {
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
        }

        .card, .report-card {
            border: none !important;
            box-shadow: none !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        .print-header-banner {
            display: block !important;
            margin-bottom: 12px !important;
        }

        /* Ensure table fills paper and keeps headers on multiple pages */
        .table-responsive {
            overflow: visible !important;
        }

        table.report-table {
            width: 100% !important;
            border-collapse: collapse !important;
            page-break-inside: auto;
        }

        table.report-table thead {
            display: table-header-group !important; /* Repeats table headers on subsequent pages */
        }

        table.report-table tr {
            page-break-inside: avoid !important;
            page-break-after: auto;
        }

        table.report-table th, 
        table.report-table td {
            border: 1px solid #ddd !important;
            padding: 5px 6px !important;
            word-break: break-word;
            overflow-wrap: break-word;
        }

        .badge {
            border: 1px solid #ccc !important;
            color: #000 !important;
            background: transparent !important;
        }
    }
</style>
@endpush

@push('scripts')
<script>
(function() {
    // Column Definitions
    const ALL_COLUMNS = [
        { id: 'id', label: '# (Index)', defaultVisible: true },
        { id: 'identification', label: 'Identification (Name / Enrollment)', defaultVisible: true },
        { id: 'contact', label: 'Contact & Family', defaultVisible: true },
        { id: 'academic', label: 'Academic Path (Course / Batch)', defaultVisible: true },
        { id: 'mentor', label: 'Mentor', defaultVisible: true },
        { id: 'location', label: 'Location / Village', defaultVisible: true },
        { id: 'fees', label: 'Fee Summary', defaultVisible: true },
        { id: 'status', label: 'Status', defaultVisible: true }
    ];

    const STORAGE_KEY = 'uvchm_student_report_print_config_v1';

    // State
    let config = {
        columns: JSON.parse(JSON.stringify(ALL_COLUMNS)),
        orientation: 'portrait',
        paperSize: 'A4',
        margins: 'default',
        customMarginMm: 8,
        fontSize: 'medium',
        reportTitle: 'Student Data Intelligence Report',
        showMentor: true,
        showDate: true
    };

    // Load persisted preferences if available
    function loadSavedConfig() {
        try {
            const saved = localStorage.getItem(STORAGE_KEY);
            if (saved) {
                const parsed = JSON.parse(saved);
                // Ensure all standard columns exist
                const validIds = new Set(ALL_COLUMNS.map(c => c.id));
                const loadedCols = (parsed.columns || []).filter(c => validIds.has(c.id));
                
                // Add any missing new columns
                ALL_COLUMNS.forEach(defaultCol => {
                    if (!loadedCols.some(c => c.id === defaultCol.id)) {
                        loadedCols.push({ ...defaultCol });
                    }
                });

                config = { ...config, ...parsed, columns: loadedCols };
            }
        } catch (e) {
            console.error('Error loading config:', e);
        }
    }

    function saveConfig() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(config));
        } catch (e) {
            console.error('Error saving config:', e);
        }
    }

    // Render Column list in Modal
    function renderColumnList() {
        const listEl = document.getElementById('columnConfigList');
        if (!listEl) return;
        listEl.innerHTML = '';

        config.columns.forEach((col, index) => {
            const item = document.createElement('div');
            item.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-3';
            
            const isFirst = index === 0;
            const isLast = index === config.columns.length - 1;

            item.innerHTML = `
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input col-toggle-cb" id="col_chk_${col.id}" data-col-id="${col.id}" ${col.defaultVisible ? 'checked' : ''}>
                    <label class="custom-control-label font-weight-bold text-dark" for="col_chk_${col.id}">${col.label}</label>
                </div>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary btn-xs py-0 btn-move-up" data-index="${index}" ${isFirst ? 'disabled' : ''} title="Move Up">
                        <i class="fas fa-arrow-up"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-xs py-0 btn-move-down" data-index="${index}" ${isLast ? 'disabled' : ''} title="Move Down">
                        <i class="fas fa-arrow-down"></i>
                    </button>
                </div>
            `;
            listEl.appendChild(item);
        });

        // Event listeners for checkboxes
        listEl.querySelectorAll('.col-toggle-cb').forEach(cb => {
            cb.addEventListener('change', function() {
                const colId = this.dataset.colId;
                const target = config.columns.find(c => c.id === colId);
                if (target) target.defaultVisible = this.checked;
                applyConfigToTable();
                updateLivePreview();
                saveConfig();
            });
        });

        // Event listeners for move up/down
        listEl.querySelectorAll('.btn-move-up').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const idx = parseInt(this.dataset.index, 10);
                if (idx > 0) {
                    const temp = config.columns[idx];
                    config.columns[idx] = config.columns[idx - 1];
                    config.columns[idx - 1] = temp;
                    renderColumnList();
                    applyConfigToTable();
                    updateLivePreview();
                    saveConfig();
                }
            });
        });

        listEl.querySelectorAll('.btn-move-down').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const idx = parseInt(this.dataset.index, 10);
                if (idx < config.columns.length - 1) {
                    const temp = config.columns[idx];
                    config.columns[idx] = config.columns[idx + 1];
                    config.columns[idx + 1] = temp;
                    renderColumnList();
                    applyConfigToTable();
                    updateLivePreview();
                    saveConfig();
                }
            });
        });
    }

    // Apply configuration to DOM table & page CSS
    function applyConfigToTable() {
        const table = document.getElementById('studentReportTable');
        if (!table) return;

        const headerRow = document.getElementById('tableHeaderRow');
        const rows = document.querySelectorAll('#tableBody tr');

        // Order mapping
        const orderMap = {};
        config.columns.forEach((col, idx) => {
            orderMap[col.id] = { order: idx, visible: col.defaultVisible };
        });

        // Reorder headers & toggle visibility
        const thElements = Array.from(headerRow.querySelectorAll('th.col-cell'));
        thElements.sort((a, b) => {
            const orderA = orderMap[a.dataset.colId]?.order ?? 99;
            const orderB = orderMap[b.dataset.colId]?.order ?? 99;
            return orderA - orderB;
        });

        thElements.forEach(th => {
            const colId = th.dataset.colId;
            const visible = orderMap[colId]?.visible !== false;
            th.style.display = visible ? '' : 'none';
            headerRow.appendChild(th);
        });

        // Reorder cells in each row & toggle visibility
        rows.forEach(tr => {
            const cells = Array.from(tr.querySelectorAll('td.col-cell'));
            if (cells.length === 0) return; // empty row fallback
            cells.sort((a, b) => {
                const orderA = orderMap[a.dataset.colId]?.order ?? 99;
                const orderB = orderMap[b.dataset.colId]?.order ?? 99;
                return orderA - orderB;
            });
            cells.forEach(td => {
                const colId = td.dataset.colId;
                const visible = orderMap[colId]?.visible !== false;
                td.style.display = visible ? '' : 'none';
                tr.appendChild(td);
            });
        });

        // Apply metadata to print header banner
        const titleEl = document.querySelector('.print-title-text');
        if (titleEl) titleEl.textContent = config.reportTitle || 'Student Report';

        const mentorWrap = document.querySelector('.print-mentor-wrapper');
        if (mentorWrap) mentorWrap.style.display = config.showMentor ? '' : 'none';

        const dateWrap = document.querySelector('.print-date-wrapper');
        if (dateWrap) dateWrap.style.display = config.showDate ? '' : 'none';

        // Update dynamic @page CSS rule for orientation, paper size & margin
        updateDynamicPrintCSS();
    }

    function updateDynamicPrintCSS() {
        let styleTag = document.getElementById('dynamicPrintRuleTag');
        if (!styleTag) {
            styleTag = document.createElement('style');
            styleTag.id = 'dynamicPrintRuleTag';
            document.head.appendChild(styleTag);
        }

        let marginValue = '12mm';
        if (config.margins === 'narrow') marginValue = '6mm';
        else if (config.margins === 'custom') marginValue = (config.customMarginMm || 8) + 'mm';

        let fontSizePt = '10.5pt';
        if (config.fontSize === 'small') fontSizePt = '9pt';
        else if (config.fontSize === 'large') fontSizePt = '12pt';

        styleTag.innerHTML = `
            @page {
                size: A4 ${config.orientation};
                margin: ${marginValue};
            }
            @media print {
                html, body, table.report-table {
                    font-size: ${fontSizePt} !important;
                }
            }
        `;
    }

    // Live Print Preview generator
    function updateLivePreview() {
        const previewContainer = document.getElementById('printPreviewSheet');
        const badge = document.getElementById('previewOrientationBadge');
        if (!previewContainer) return;

        if (badge) {
            badge.textContent = `A4 ${config.orientation.toUpperCase()} (${config.fontSize})`;
        }

        previewContainer.className = `preview-sheet shadow bg-white p-3 ${config.orientation}`;

        let marginValue = '12px';
        if (config.margins === 'narrow') marginValue = '6px';
        else if (config.margins === 'custom') marginValue = `${config.customMarginMm || 8}px`;
        previewContainer.style.padding = marginValue;

        let fontSizePx = '13px';
        if (config.fontSize === 'small') fontSizePx = '11px';
        else if (config.fontSize === 'large') fontSizePx = '15px';
        previewContainer.style.fontSize = fontSizePx;

        // Clone the printable header & table
        const headerBanner = document.querySelector('.print-header-banner');
        const table = document.getElementById('studentReportTable');

        let html = '';
        if (headerBanner) {
            const clonedHeader = headerBanner.cloneNode(true);
            clonedHeader.style.display = 'block';
            html += clonedHeader.outerHTML;
        }

        if (table) {
            const clonedTable = table.cloneNode(true);
            clonedTable.style.fontSize = fontSizePx;
            clonedTable.className = 'table table-bordered table-sm mt-2';
            html += clonedTable.outerHTML;
        }

        previewContainer.innerHTML = html;
    }

    // Wire Modal Inputs
    function setupFormListeners() {
        const orientationSelect = document.getElementById('printOrientation');
        const marginsSelect = document.getElementById('printMargins');
        const customMarginGroup = document.getElementById('customMarginGroup');
        const customMarginInput = document.getElementById('customMarginInput');
        const fontSizeSelect = document.getElementById('printFontSize');
        const reportTitleInput = document.getElementById('printReportTitle');
        const showMentorCheck = document.getElementById('printShowMentor');
        const showDateCheck = document.getElementById('printShowDate');

        // Populate form from state
        if (orientationSelect) orientationSelect.value = config.orientation;
        if (marginsSelect) marginsSelect.value = config.margins;
        if (customMarginInput) customMarginInput.value = config.customMarginMm;
        if (customMarginGroup) customMarginGroup.style.display = config.margins === 'custom' ? '' : 'none';
        if (fontSizeSelect) fontSizeSelect.value = config.fontSize;
        if (reportTitleInput) reportTitleInput.value = config.reportTitle;
        if (showMentorCheck) showMentorCheck.checked = config.showMentor;
        if (showDateCheck) showDateCheck.checked = config.showDate;

        // Select All / Deselect All / Reset
        document.getElementById('btnSelectAllCols')?.addEventListener('click', () => {
            config.columns.forEach(c => c.defaultVisible = true);
            renderColumnList();
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        document.getElementById('btnDeselectAllCols')?.addEventListener('click', () => {
            // Keep at least the identification column or none
            config.columns.forEach(c => c.defaultVisible = false);
            renderColumnList();
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        document.getElementById('btnResetCols')?.addEventListener('click', () => {
            config.columns = JSON.parse(JSON.stringify(ALL_COLUMNS));
            config.orientation = 'portrait';
            config.margins = 'default';
            config.customMarginMm = 8;
            config.fontSize = 'medium';
            config.reportTitle = 'Student Data Intelligence Report';
            config.showMentor = true;
            config.showDate = true;

            // Sync controls
            if (orientationSelect) orientationSelect.value = 'portrait';
            if (marginsSelect) marginsSelect.value = 'default';
            if (customMarginGroup) customMarginGroup.style.display = 'none';
            if (fontSizeSelect) fontSizeSelect.value = 'medium';
            if (reportTitleInput) reportTitleInput.value = config.reportTitle;
            if (showMentorCheck) showMentorCheck.checked = true;
            if (showDateCheck) showDateCheck.checked = true;

            renderColumnList();
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        orientationSelect?.addEventListener('change', function() {
            config.orientation = this.value;
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        marginsSelect?.addEventListener('change', function() {
            config.margins = this.value;
            if (customMarginGroup) {
                customMarginGroup.style.display = this.value === 'custom' ? '' : 'none';
            }
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        customMarginInput?.addEventListener('input', function() {
            config.customMarginMm = parseInt(this.value, 10) || 8;
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        fontSizeSelect?.addEventListener('change', function() {
            config.fontSize = this.value;
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        reportTitleInput?.addEventListener('input', function() {
            config.reportTitle = this.value;
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        showMentorCheck?.addEventListener('change', function() {
            config.showMentor = this.checked;
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });

        showDateCheck?.addEventListener('change', function() {
            config.showDate = this.checked;
            applyConfigToTable();
            updateLivePreview();
            saveConfig();
        });
    }

    // Modal shown hook to update preview accurately
    $('#customisePrintModal').on('shown.bs.modal', function() {
        updateLivePreview();
    });

    // Global print trigger functions
    window.triggerPrint = function() {
        applyConfigToTable();
        // Check if there are more records than currently loaded in the DOM table
        const totalRecords = {{ (int) $paginatedResults->total() }};
        const loadedRecords = {{ (int) $paginatedResults->count() }};
        const isAllSelected = "{{ request('per_page') }}" === 'all';

        if (!isAllSelected && totalRecords > loadedRecords) {
            const confirmed = confirm(
                `Only ${loadedRecords} of ${totalRecords} students are currently visible on this page. Printing now will only print these ${loadedRecords} records.\n\nClick "OK" to switch to "All Students" and load all ${totalRecords} records for a complete print, or "Cancel" to print only the current page.`
            );
            if (confirmed) {
                const url = new URL(window.location.href);
                url.searchParams.set('per_page', 'all');
                url.searchParams.delete('page');
                url.searchParams.set('auto_print', '1');
                window.location.href = url.toString();
                return;
            }
        }

        window.print();
    };

    window.executeConfiguredPrint = function() {
        $('#customisePrintModal').modal('hide');
        setTimeout(() => {
            window.triggerPrint();
        }, 300);
    };

    window.exportConfiguredExcel = function() {
        // Collect currently visible columns in user-configured order
        const visibleCols = config.columns
            .filter(c => c.defaultVisible !== false)
            .map(c => c.id);

        const currentUrl = new URL("{{ route('admin.reports.students.export') }}", window.location.origin);
        // Include existing query filters from current page (mentor, course, batch, search, etc.)
        const searchParams = new URLSearchParams(window.location.search);
        searchParams.forEach((val, key) => {
            if (key !== 'page' && key !== 'per_page') {
                currentUrl.searchParams.set(key, val);
            }
        });
        currentUrl.searchParams.set('format', 'xlsx');
        if (visibleCols.length > 0) {
            currentUrl.searchParams.set('columns', visibleCols.join(','));
        }

        window.location.href = currentUrl.toString();
    };

    // Initialize
    loadSavedConfig();
    renderColumnList();
    setupFormListeners();
    applyConfigToTable();

    // Auto-trigger print if redirected with all students
    if (new URLSearchParams(window.location.search).get('auto_print') === '1') {
        const cleanUrl = new URL(window.location.href);
        cleanUrl.searchParams.delete('auto_print');
        window.history.replaceState({}, '', cleanUrl.toString());
        setTimeout(() => {
            window.print();
        }, 500);
    }
})();
</script>
@endpush
@endsection
