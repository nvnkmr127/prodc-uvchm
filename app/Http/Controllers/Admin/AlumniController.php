<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlumniController extends Controller
{
    public function index(): View
    {
        // Fetch all students with the 'graduated' status.
        // Eager-load studentFees so the fee-paid summary in the view avoids N+1 queries.
        $alumni = Student::where('status', 'graduated')
            ->with(['batch.course', 'studentFees'])
            ->latest()
            ->get();

        return view('admin.alumni.index', compact('alumni'));
    }

    public function approve(Request $request, Student $student): RedirectResponse
    {
        $student->update([
            'alumni_status' => 'approved',
            'alumni_approved_at' => now(),
            'alumni_approved_by' => $request->user()?->id,
        ]);

        return redirect()->route('admin.alumni.index')->with('success', "{$student->name} approved for alumni directory.");
    }

    public function reject(Student $student): RedirectResponse
    {
        $student->update([
            'alumni_status' => 'rejected',
            'alumni_approved_at' => null,
            'alumni_approved_by' => null,
        ]);

        return redirect()->route('admin.alumni.index')->with('success', "{$student->name} rejected from alumni directory.");
    }
}
