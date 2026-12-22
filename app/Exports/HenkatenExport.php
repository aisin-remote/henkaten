<?php

namespace App\Exports;

use App\Models\Henkaten;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\FromCollection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HenkatenExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    protected $originId;
    protected $startDate;
    protected $endDate;

    public function __construct($originId = null, $startDate = null, $endDate = null)
    {
        $this->originId = $originId;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function collection()
    {
        return Henkaten::with(['line.origin', 'approval', 'qualityInspection', 'henkatenManagement', 'troubleshoot', 'reference'])
            ->withReportStatus()
            ->when($this->originId, function ($q) {
                $q->whereHas('line', function ($query) {
                    $query->where('origin_id', $this->originId);
                });
            })
            ->when($this->startDate && $this->endDate, function ($q) {
                $q->where('date', '>=', Carbon::parse($this->startDate)->startOfDay())
                    ->where('date', '<', Carbon::parse($this->endDate)->startOfDay()->addDay());
            })
            ->get();
    }

    public function headings(): array
    {
        return [
            'Henkaten Time',
            'Type',
            'Line',
            'Abnormality',
            'Category',
            'Table No',
            'Troubleshoot',
            'Troubleshoot Time',
            'Status',
            'Result Check',
            'Report Abnormality',
            'Part',
            'Before',
            'After',
            'PIC Quality',
            'Quality Status',
            'Judgement Scope',
            'Quality Approved By',
            'Quality Approved At',
            'Done By',
            'JP Approval',
            'Leader Approval / Mengetahui',
            'Supervisor Approval / Mengetahui',
            'Manager Approval / Mengetahui',
            'Bypass Quality?',
            'Nomor Kasus',
            'Kode Mesin',
            'Nama Mesin',
        ];
    }

    public function map($h): array
    {
        $ts = $h->troubleshoot;
        $quality = $h->qualitySummary();
        $approval = $h->getRelation('approval');

        return [
            optional($h)->created_at ? $h->created_at->format('Y-m-d H:i:s') : null,
            strtoupper($h->{'4M'}),
            optional($h->line)->name,
            $h->abnormality,
            $h->category,
            $h->table_numbers,
            optional($ts)->troubleshoot,
            optional($ts)->created_at ? $ts->created_at->format('Y-m-d H:i:s') : null,
            Henkaten::reportStatusLabel($h->approval_lengkap, $h->sudah_ditangani),
            $ts?->result_check,
            $quality['inspection_report'],
            $quality['part'],
            $quality['before_treatment'],
            $quality['after_treatment'],
            $quality['pic_quality'],
            $quality['state'],
            $quality['badge_label'],
            $quality['approved_by'],
            $quality['approved_at']?->format('Y-m-d H:i:s'),
            optional($ts?->employee)->name ?? $ts?->done_by,
            $approval?->jp,
            $approval?->ldr,
            $approval?->spv,
            $approval?->mgr,
            $approval?->approved_without_quality ? 'Ya (Notif MGR)' : 'Tidak',
            $h->case_number,
            $h->reference?->machine_code,
            $h->reference?->machine_name,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $rowCount = $sheet->getHighestDataRow();
        $columnCount = count($this->headings());

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnCount);
        $cellRange = "A1:{$lastCol}{$rowCount}";

        $sheet->getStyle($cellRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        return [];
    }
}
