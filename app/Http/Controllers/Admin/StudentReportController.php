<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Exports\StudentReportExport;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentReportController extends Controller
{
    private function getBaseQuery(Request $request)
    {
        $batchId = $request->input('batch_id');
        $courseId = $request->input('course_id');
        $mentorId = $request->input('mentor_id');
        $search = $request->input('search');
        $isInternship = $request->has('is_internship') && $request->input('is_internship') === '1';

        $query = Student::query()
            ->with(['batch.course', 'mentor'])
            ->where('status', '!=', 'dropout');

        if ($batchId) {
            $query->where('batch_id', $batchId);
        }

        if ($courseId) {
            $query->whereHas('batch', function($q) use ($courseId) {
                $q->where('course_id', $courseId);
            });
        }

        if ($mentorId) {
            if ($mentorId === 'unassigned') {
                $query->whereNull('mentor_id');
            } else {
                $mentorUser = User::find($mentorId);
                if ($mentorUser && filled($mentorUser->name)) {
                    // Match mentor by ID or by identical mentor name (handles duplicated user accounts)
                    $sameNamedIds = User::where('name', $mentorUser->name)->pluck('id')->toArray();
                    $query->whereIn('mentor_id', $sameNamedIds);
                } else {
                    $query->where('mentor_id', $mentorId);
                }
            }
        }

        if ($isInternship) {
            $query->whereHas('batch', function($q) {
                $q->where('is_on_internship', true);
            });
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('enrollment_number', 'LIKE', "%{$search}%")
                  ->orWhere('student_mobile', 'LIKE', "%{$search}%")
                  ->orWhere('father_mobile', 'LIKE', "%{$search}%")
                  ->orWhere('village', 'LIKE', "%{$search}%")
                  ->orWhere('father_name', 'LIKE', "%{$search}%");
            });
        }

        return $query;
    }

    public function index(Request $request)
    {
        $perPageInput = $request->input('per_page', 25);
        $query = $this->getBaseQuery($request);

        if ($perPageInput === 'all' || $perPageInput === '-1') {
            $totalCount = (clone $query)->count();
            $perPage = max($totalCount, 1);
        } else {
            $perPage = (int) $perPageInput;
            if ($perPage <= 0) $perPage = 25;
        }

        $paginatedResults = $query->latest()->paginate($perPage)->appends($request->all());
        
        // Dropdown Data
        $courses = Course::orderBy('name')->get();
        $batches = Batch::when($request->course_id, function($q) use ($request) {
            return $q->where('course_id', $request->course_id);
        })->where('status', 'active')->orderBy('name')->get();
        $mentors = User::where('status', 'active')
            ->orWhereIn('id', Student::whereNotNull('mentor_id')->select('mentor_id'))
            ->orderBy('name')
            ->get()
            ->unique(fn($u) => trim(strtolower($u->name)))
            ->values();

        return view('admin.reports.students.index', compact(
            'paginatedResults', 'courses', 'batches', 'mentors'
        ));
    }

    public function export(Request $request)
    {
        $results = $this->getBaseQuery($request)->latest()->get();
        $format = strtolower($request->input('format', 'xlsx'));
        $columnsParam = $request->input('columns');
        $columns = is_array($columnsParam) ? $columnsParam : (is_string($columnsParam) && strlen($columnsParam) ? explode(',', $columnsParam) : null);

        $filename = 'Student_Report_'.now()->format('Ymd_His');

        if ($format === 'xlsx' || $format === 'excel') {
            return Excel::download(new StudentReportExport($results, $columns), "{$filename}.xlsx");
        }

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename={$filename}.csv",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $callback = function() use ($results) {
            $file = fopen('php://output', 'w');
            fputcsv($file, [
                '#', 
                'Enrollment No',
                'Biometric Code',
                'Name', 
                'Gender',
                'DOB',
                'Age',
                'Father Name', 
                'Student Mobile', 
                'Father Mobile', 
                'Village/Address', 
                'Course', 
                'Batch', 
                'Mentor',
                'Internship',
                'Total Fee', 
                'Paid Fee', 
                'Outstanding Fee',
                'Admission Date',
                'Certificate Received',
                'Status'
            ]);

            foreach ($results as $index => $student) {
                $financials = $student->getFinancialSummary();
                
                fputcsv($file, [
                    $index + 1,
                    $student->enrollment_number,
                    $student->biometric_employee_code ?? 'N/A',
                    $student->name,
                    ucfirst($student->gender ?? 'N/A'),
                    $student->dob ? $student->dob->format('Y-m-d') : 'N/A',
                    $student->age ?? 'N/A',
                    $student->father_name,
                    $student->student_mobile,
                    $student->father_mobile,
                    $student->village,
                    $student->course_name,
                    $student->batch_name,
                    $student->mentor ? $student->mentor->name : 'Unassigned',
                    ($student->batch && $student->batch->is_on_internship) ? 'Yes' : 'No',
                    $financials['total_fees'],
                    $financials['total_paid'],
                    $financials['total_outstanding'],
                    $student->admission_date ? $student->admission_date->format('Y-m-d') : 'N/A',
                    $student->is_certificate_received ? 'Yes' : 'No',
                    ucfirst($student->status)
                ]);
            }
            fclose($file);
        };

        return new StreamedResponse($callback, 200, $headers);
    }
}
