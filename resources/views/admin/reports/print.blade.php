<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Penggunaan Ruangan Lab GWM Lantai 8 ({{ $dateFrom }} s/d {{ $dateTo }})</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <style>
        body {
            background-color: #ffffff;
            color: #111827;
            font-size: 0.9rem;
        }
        .print-toolbar {
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
        .report-header {
            border-bottom: 2px solid #111827;
            padding-bottom: 0.75rem;
            margin-bottom: 1.25rem;
        }
        table {
            font-size: 0.82rem;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                margin: 0;
                padding: 0;
                font-size: 11pt;
            }
            .container {
                max-width: 100% !important;
                width: 100% !important;
                padding: 0 !important;
            }
            .table {
                border-color: #374151 !important;
            }
            .page-break-before {
                page-break-before: always;
            }
        }
    </style>
</head>
<body>
    <div class="print-toolbar py-2 px-3 mb-4 no-print">
        <div class="container d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-secondary">Gunakan tombol Cetak lalu pilih <strong>Save as PDF</strong> untuk menyimpan laporan ini sebagai berkas PDF.</span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-primary fw-semibold" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
                <a href="{{ route('admin.reports.usage', array_filter(['period_id' => $selectedPeriod?->id, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'room_id' => $selectedRoomId])) }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
            </div>
        </div>
    </div>

    <main class="container py-3">
        <header class="report-header">
            <h1 class="h4 fw-bold mb-1">Laporan Rekapitulasi Penggunaan Ruangan Laboratorium Komputer GWM Lantai 8</h1>
            <div class="small text-secondary">
                Periode: <strong class="text-dark">{{ $selectedPeriod ? $selectedPeriod->name : 'Rentang Kustom' }}</strong>
                | Tanggal: <strong class="text-dark">{{ \App\Support\DateFormatter::shortDate($dateFrom) }} s/d {{ \App\Support\DateFormatter::shortDate($dateTo) }}</strong>
                | Hari Operasional: <strong class="text-dark">{{ $summary['operating_days'] }} hari</strong>
                | Dicetak: {{ \App\Support\DateFormatter::shortDateTime($generatedAt) }} WIB oleh {{ $generatedBy }}
            </div>
        </header>

        <section class="mb-4">
            <h2 class="h6 fw-bold mb-2">1. Ringkasan Utilisasi per Ruangan</h2>
            <table class="table table-bordered table-sm align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Kode Lab</th>
                        <th>Nama Lab</th>
                        <th class="text-end">Kapasitas</th>
                        <th class="text-end">Sesi Kuliah</th>
                        <th class="text-end">Jam Kuliah</th>
                        <th class="text-end">Peminjaman Disetujui</th>
                        <th class="text-end">Jam Peminjaman</th>
                        <th class="text-end">Total Jam</th>
                        <th class="text-end">Utilisasi (%)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($roomStats as $stat)
                        <tr>
                            <td class="fw-semibold">{{ $stat['room_id'] }}</td>
                            <td>{{ $stat['room_name'] }}</td>
                            <td class="text-end">{{ $stat['capacity'] }}</td>
                            <td class="text-end">{{ $stat['lecture_sessions'] }}</td>
                            <td class="text-end">{{ number_format($stat['lecture_hours'], 1) }}</td>
                            <td class="text-end">{{ $stat['approved_bookings'] }}</td>
                            <td class="text-end">{{ number_format($stat['booking_hours'], 1) }}</td>
                            <td class="text-end fw-semibold">{{ number_format($stat['total_used_hours'], 1) }}</td>
                            <td class="text-end fw-semibold">{{ number_format($stat['utilization_pct'], 1) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="3">Total / Rata-rata ({{ $summary['room_count'] }} Ruangan)</td>
                        <td class="text-end">{{ $summary['total_lecture_sessions'] }}</td>
                        <td class="text-end">{{ number_format($summary['total_lecture_hours'], 1) }}</td>
                        <td class="text-end">{{ $summary['total_approved_bookings'] }}</td>
                        <td class="text-end">{{ number_format($summary['total_booking_hours'], 1) }}</td>
                        <td class="text-end">{{ number_format($summary['total_used_hours'], 1) }}</td>
                        <td class="text-end">{{ number_format($summary['avg_utilization_pct'], 1) }}%</td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <section class="mb-5">
            <h2 class="h6 fw-bold mb-2">2. Daftar Peminjaman Ruangan ({{ $bookingDetails->count() }} Slot)</h2>
            @if($bookingDetails->isEmpty())
                <p class="small text-secondary fst-italic">Tidak terdapat peminjaman ruangan pada rentang tanggal yang dipilih.</p>
            @else
                <table class="table table-bordered table-sm align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal</th>
                            <th>Waktu</th>
                            <th>Ruangan</th>
                            <th>Peminjam / PIC</th>
                            <th>Tujuan Kegiatan</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($bookingDetails as $dt)
                            <tr>
                                <td class="text-nowrap">{{ \App\Support\DateFormatter::shortDate($dt->booking_date) }}</td>
                                <td class="text-nowrap">{{ substr((string) $dt->start_time, 0, 5) }} - {{ substr((string) $dt->end_time, 0, 5) }}</td>
                                <td class="fw-semibold text-nowrap">{{ $dt->room_id }}</td>
                                <td>{{ $dt->booking?->requester_name ?? '-' }}</td>
                                <td>{{ $dt->booking?->purpose ?? '-' }}</td>
                                <td class="text-nowrap">{{ $dt->status_label }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <div class="row mt-5 pt-3">
            <div class="col-7"></div>
            <div class="col-5 text-center small">
                <div>Bandung, {{ \App\Support\DateFormatter::fullDate($generatedAt) }}</div>
                <div class="fw-semibold mt-1">Kepala Laboratorium Komputer GWM Lantai 8</div>
                <div style="height: 64px;"></div>
                <div class="border-top d-inline-block px-4 pt-1">( ______________________________ )</div>
            </div>
        </div>
    </main>
</body>
</html>
