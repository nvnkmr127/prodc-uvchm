<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StudentReportExport implements FromCollection, WithHeadings, WithMapping, WithStyles, ShouldAutoSize
{
    protected $students;
    protected $columns;

    /**
     * @param \Illuminate\Support\Collection $students
     * @param array|null $columns e.g. ['id', 'identification', 'contact', 'academic', 'mentor', 'location', 'fees', 'status']
     */
    public function __construct($students, ?array $columns = null)
    {
        $this->students = collect($students);
        $this->columns = $columns;
    }

    public function collection()
    {
        return $this->students;
    }

    public function headings(): array
    {
        // If specific customizable columns were passed
        if (!empty($this->columns)) {
            $columnHeadingsMap = [
                'id' => '#',
                'identification' => 'Student Name / Enrollment',
                'contact' => 'Contact & Mobile',
                'academic' => 'Course & Batch',
                'mentor' => 'Assigned Mentor',
                'location' => 'Location / Village',
                'fees' => 'Fee Summary (Total / Paid / Due)',
                'status' => 'Status',
            ];

            $headings = [];
            foreach ($this->columns as $colId) {
                if (isset($columnHeadingsMap[$colId])) {
                    $headings[] = $columnHeadingsMap[$colId];
                }
            }
            return $headings;
        }

        // Default all columns
        return [
            '#',
            'Enrollment No',
            'Biometric Code',
            'Student Name',
            'Gender',
            'DOB',
            'Age',
            'Father Name',
            'Student Mobile',
            'Father Mobile',
            'Village / Address',
            'Course',
            'Batch',
            'Assigned Mentor',
            'Internship',
            'Total Fee',
            'Paid Fee',
            'Outstanding Fee',
            'Admission Date',
            'Certificate Received',
            'Status',
        ];
    }

    public function map($student): array
    {
        static $index = 0;
        $index++;

        $financials = $student->getFinancialSummary();
        $mentorName = $student->mentor ? $student->mentor->name : 'Unassigned';

        if (!empty($this->columns)) {
            $row = [];
            foreach ($this->columns as $colId) {
                switch ($colId) {
                    case 'id':
                        $row[] = $index;
                        break;
                    case 'identification':
                        $row[] = $student->name . ($student->enrollment_number ? ' (' . $student->enrollment_number . ')' : '');
                        break;
                    case 'contact':
                        $row[] = $student->student_mobile . ($student->father_name ? ' | Father: ' . $student->father_name : '') . ($student->father_mobile ? ' (' . $student->father_mobile . ')' : '');
                        break;
                    case 'academic':
                        $row[] = ($student->course_name ?: 'N/A') . ' - ' . ($student->batch_name ?: 'N/A') . (($student->batch && $student->batch->is_on_internship) ? ' [INTERNSHIP]' : '');
                        break;
                    case 'mentor':
                        $row[] = $mentorName;
                        break;
                    case 'location':
                        $row[] = $student->village ?: 'N/A';
                        break;
                    case 'fees':
                        $row[] = 'Total: ₹' . number_format($financials['total_fees'], 2) . ' | Paid: ₹' . number_format($financials['total_paid'], 2) . ' | Due: ₹' . number_format($financials['total_outstanding'], 2);
                        break;
                    case 'status':
                        $row[] = ucfirst($student->status);
                        break;
                }
            }
            return $row;
        }

        return [
            $index,
            $student->enrollment_number ?: 'N/A',
            $student->biometric_employee_code ?? 'N/A',
            $student->name,
            ucfirst($student->gender ?? 'N/A'),
            $student->dob ? $student->dob->format('Y-m-d') : 'N/A',
            $student->age ?? 'N/A',
            $student->father_name ?: 'N/A',
            $student->student_mobile,
            $student->father_mobile ?: 'N/A',
            $student->village ?: 'N/A',
            $student->course_name ?: 'N/A',
            $student->batch_name ?: 'N/A',
            $mentorName,
            ($student->batch && $student->batch->is_on_internship) ? 'Yes' : 'No',
            $financials['total_fees'],
            $financials['total_paid'],
            $financials['total_outstanding'],
            $student->admission_date ? $student->admission_date->format('Y-m-d') : 'N/A',
            $student->is_certificate_received ? 'Yes' : 'No',
            ucfirst($student->status)
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4E73DF'], // Primary theme header
                ],
                'alignment' => [
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }
}
