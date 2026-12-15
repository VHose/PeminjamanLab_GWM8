<?php

namespace App\Http\Controllers;

use App\Support\DateFormatter;
use App\Support\RoomUsageReportBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $report = RoomUsageReportBuilder::buildFromRequest($request);

        return view('admin.reports.usage', $report);
    }

    public function printView(Request $request): View
    {
        $report = RoomUsageReportBuilder::buildFromRequest($request);
        $report['generatedAt'] = now();
        $report['generatedBy'] = $request->user()?->name ?? '-';

        return view('admin.reports.print', $report);
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        $report = RoomUsageReportBuilder::buildFromRequest($request);

        $spreadsheet = new Spreadsheet;
        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '0D6EFD'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ];

        // Sheet 1: Rekap Utilisasi Ruangan
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Rekap Utilisasi');
        $headers1 = [
            'Kode Lab',
            'Nama Laboratorium',
            'Kapasitas',
            'Sesi Kuliah Aktif',
            'Jam Kuliah',
            'Peminjaman Disetujui',
            'Jam Peminjaman',
            'Total Jam Terpakai',
            'Jam Tersedia',
            'Utilisasi (%)',
        ];
        $this->writeHeaderRow($sheet1, $headers1, $headerStyle);

        $rowNum = 2;
        foreach ($report['roomStats'] as $stat) {
            $sheet1->setCellValueExplicit("A{$rowNum}", (string) $stat['room_id'], DataType::TYPE_STRING);
            $sheet1->setCellValueExplicit("B{$rowNum}", (string) $stat['room_name'], DataType::TYPE_STRING);
            $sheet1->setCellValue("C{$rowNum}", (int) $stat['capacity']);
            $sheet1->setCellValue("D{$rowNum}", (int) $stat['lecture_sessions']);
            $sheet1->setCellValue("E{$rowNum}", (float) $stat['lecture_hours']);
            $sheet1->setCellValue("F{$rowNum}", (int) $stat['approved_bookings']);
            $sheet1->setCellValue("G{$rowNum}", (float) $stat['booking_hours']);
            $sheet1->setCellValue("H{$rowNum}", (float) $stat['total_used_hours']);
            $sheet1->setCellValue("I{$rowNum}", (float) $stat['available_hours']);
            $sheet1->setCellValue("J{$rowNum}", (float) $stat['utilization_pct']);
            $rowNum++;
        }
        $this->autoSizeColumns($sheet1, count($headers1));

        // Sheet 2: Rincian Peminjaman
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Rincian Peminjaman');
        $headers2 = [
            'ID Booking',
            'Tanggal Pengajuan',
            'Peminjam / PIC',
            'Email Akun',
            'Tujuan Kegiatan',
            'Ruangan',
            'Tanggal Kegiatan',
            'Jam Mulai',
            'Jam Selesai',
            'Status Ruangan',
            'Catatan Keputusan',
        ];
        $this->writeHeaderRow($sheet2, $headers2, $headerStyle);

        $rowNum = 2;
        foreach ($report['bookingDetails'] as $dt) {
            $booking = $dt->booking;
            $sheet2->setCellValueExplicit("A{$rowNum}", '#'.($booking?->id ?? $dt->booking_id), DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit(
                "B{$rowNum}",
                $booking && $booking->created_at ? DateFormatter::shortDateTime($booking->created_at) : '-',
                DataType::TYPE_STRING
            );
            $sheet2->setCellValueExplicit("C{$rowNum}", (string) ($booking?->requester_name ?? '-'), DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit("D{$rowNum}", (string) ($booking?->user?->email ?? '-'), DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit("E{$rowNum}", (string) ($booking?->purpose ?? '-'), DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit("F{$rowNum}", (string) ($dt->room?->labelWithCapacity() ?? $dt->room_id), DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit("G{$rowNum}", $dt->booking_date->toDateString(), DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit("H{$rowNum}", substr((string) $dt->start_time, 0, 5), DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit("I{$rowNum}", substr((string) $dt->end_time, 0, 5), DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit("J{$rowNum}", (string) $dt->status_label, DataType::TYPE_STRING);
            $sheet2->setCellValueExplicit("K{$rowNum}", (string) ($booking?->decision_note ?? '-'), DataType::TYPE_STRING);
            $rowNum++;
        }
        $this->autoSizeColumns($sheet2, count($headers2));

        // Sheet 3: Log Audit Periode
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Log Audit');
        $headers3 = ['Waktu', 'Pengguna', 'Peran', 'Aksi', 'Keterangan'];
        $this->writeHeaderRow($sheet3, $headers3, $headerStyle);

        $rowNum = 2;
        foreach ($report['logs'] as $log) {
            $userName = $log->user ? $log->user->name : 'Sistem Otomatis';
            $roleName = $log->user
                ? str_replace('_', ' ', (string) ($log->user->roles->first()?->name ?? 'User'))
                : 'Sistem';
            $sheet3->setCellValueExplicit("A{$rowNum}", DateFormatter::shortDateTime($log->created_at, true, true), DataType::TYPE_STRING);
            $sheet3->setCellValueExplicit("B{$rowNum}", $userName, DataType::TYPE_STRING);
            $sheet3->setCellValueExplicit("C{$rowNum}", $roleName, DataType::TYPE_STRING);
            $sheet3->setCellValueExplicit("D{$rowNum}", (string) $log->action, DataType::TYPE_STRING);
            $sheet3->setCellValueExplicit("E{$rowNum}", (string) ($log->description ?? '-'), DataType::TYPE_STRING);
            $rowNum++;
        }
        $this->autoSizeColumns($sheet3, count($headers3));

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'laporan-penggunaan-lab-'.str_replace('-', '', $report['dateFrom']).'-'.str_replace('-', '', $report['dateTo']).'.xlsx';
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function writeHeaderRow($sheet, array $headers, array $style): void
    {
        foreach ($headers as $idx => $heading) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$colLetter}1", $heading);
        }
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray($style);
        $sheet->getRowDimension(1)->setRowHeight(24);
    }

    private function autoSizeColumns($sheet, int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $colLetter = Coordinate::stringFromColumnIndex($i);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
    }
}
