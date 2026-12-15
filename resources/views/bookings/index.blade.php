@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Daftar Peminjaman Ruangan</h1>
    </div>
    <div class="d-flex gap-2">
        @if(!auth()->user()->isInternal() && (auth()->user()->status !== 'active' || !auth()->user()->is_active))
            <button class="btn btn-secondary" disabled title="Menunggu persetujuan akun dari Kepala Lab / Staf Lab">Menunggu Persetujuan</button>
        @else
            <a href="{{ route('bookings.create') }}" class="btn btn-primary">
                Ajukan Peminjaman
            </a>
        @endif
    </div>
</div>

@include('partials.visitor-status-alert', ['compact' => false])

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Periode Semester</label>
                <select id="bookingPeriodFilter" class="form-select form-select-sm" data-default="{{ $defaultPeriodId }}">
                    <option value="">Semua Periode</option>
                    @foreach($allPeriods as $p)
                        <option value="{{ $p->id }}" data-start="{{ $p->start_date->toDateString() }}" data-end="{{ $p->end_date->toDateString() }}" @selected((string) $defaultPeriodId !== '' && (string) $defaultPeriodId === (string) $p->id)>
                            {{ $p->name }} @if($p->is_active) (Aktif) @endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Ruangan Lab</label>
                <select id="bookingRoomFilter" class="form-select form-select-sm">
                    <option value="">Semua Ruangan</option>
                    @foreach($rooms as $r)
                        <option value="{{ $r->id }}">
                            {{ $r->labelWithCapacity() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Status</label>
                <select class="form-select form-select-sm" id="bookingStatusFilter">
                    <option value="">Semua Status</option>
                    <option value="0">Menunggu Kaprodi</option>
                    <option value="1">Menunggu Kalab</option>
                    <option value="2">Diterima</option>
                    <option value="3">Ditolak</option>
                    <option value="4">Dibatalkan</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="button" id="btnResetBookingFilter" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
            </div>
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle mb-0" id="bookingsTable">
                <thead class="table-light">
                    <tr>
                        <th class="text-start">Peminjam</th>
                        <th class="text-start">Tujuan Kegiatan</th>
                        <th class="text-start text-nowrap">Tanggal Pengajuan</th>
                        <th class="text-start">Ruangan & Jadwal</th>
                        <th class="text-start">Status</th>
                        <th class="text-start" style="width: 140px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $isInternalUser = auth()->user()->isInternal();
                        $currentUser = auth()->user();
                    @endphp
                    @foreach($bookings as $booking)
                        @php
                            $statusVal = $booking->statusValue();
                            $canCancel = $booking->canBeCancelledBy($currentUser);
                            $canChange = $booking->canBeChangedBy($currentUser);

                            $dateList = [];
                            foreach ($booking->details as $d) {
                                $dateList[$d->booking_date->toDateString()] = true;
                            }
                            $rowDates = implode(',', array_keys($dateList));
                            $rowRooms = $booking->details->pluck('room_id')->unique()->join(',');
                            $firstAtt = $booking->attachments?->first();

                            $detailFilterCodes = [];
                            foreach ($booking->details as $dtItem) {
                                $dStatus = $dtItem->statusValue();
                                if ($dStatus === \App\Enums\BookingDetailStatus::APPROVED->value) {
                                    $detailFilterCodes['2'] = true;
                                } elseif ($dStatus === \App\Enums\BookingDetailStatus::REJECTED->value) {
                                    $detailFilterCodes['3'] = true;
                                } elseif ($dStatus === \App\Enums\BookingDetailStatus::CANCELLED->value) {
                                    $detailFilterCodes['4'] = true;
                                } elseif ($statusVal === \App\Enums\BookingStatus::CANCELLED->value) {
                                    $detailFilterCodes['4'] = true;
                                } elseif ($statusVal === \App\Enums\BookingStatus::REJECTED->value) {
                                    $detailFilterCodes['3'] = true;
                                } elseif ($statusVal === \App\Enums\BookingStatus::PENDING_KALAB->value) {
                                    $detailFilterCodes['1'] = true;
                                } elseif ($statusVal === \App\Enums\BookingStatus::PENDING_KAPRODI->value) {
                                    $detailFilterCodes['0'] = true;
                                }
                            }
                            if (empty($detailFilterCodes)) {
                                $detailFilterCodes[(string) $statusVal] = true;
                            }
                            $rowDetailStatuses = implode(',', array_keys($detailFilterCodes));

                            $firstDetail = $booking->details->first();
                            $bookingDateOrder = $firstDetail
                                ? ($firstDetail->booking_date->toDateString() . ' ' . substr((string) $firstDetail->start_time, 0, 8))
                                : '';
                            $submittedOrder = ($booking->created_at?->format('Y-m-d H:i:s') ?? '0000-00-00 00:00:00')
                                . '-'
                                . str_pad((string) $booking->id, 10, '0', STR_PAD_LEFT);
                        @endphp
                        <tr data-dates="{{ $rowDates }}" data-rooms="{{ $rowRooms }}" data-status="{{ $statusVal }}" data-detail-statuses="{{ $rowDetailStatuses }}">
                            <td class="text-start">
                                <div class="fw-bold">{{ $booking->pic_name ?? $booking->requester_name }}</div>
                                @if($isInternalUser && $booking->user)
                                    <div class="small text-muted text-break">{{ $booking->user->email }}</div>
                                @endif
                            </td>
                            <td class="text-start" style="max-width: 240px;">
                                <div class="text-truncate" style="max-width: 230px;" title="{{ $booking->purpose }}">{{ Str::limit($booking->purpose, 50) }}</div>
                                @if($firstAtt)
                                    <div class="mt-1">
                                        <a href="{{ route('bookings.attachments.show', [$booking, $firstAtt]) }}" target="_blank" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 py-0 px-2" title="Lihat Lampiran: {{ $firstAtt->original_name }}" aria-label="Lihat Lampiran">
                                            @include('partials.icon', ['name' => 'paperclip', 'size' => 13])
                                            <span>Lihat Lampiran</span>
                                        </a>
                                    </div>
                                @endif
                            </td>
                            <td class="text-start text-nowrap" data-order="{{ $submittedOrder }}">
                                @if($booking->created_at)
                                    <div class="fw-semibold">{{ \App\Support\DateFormatter::shortDate($booking->created_at) }}</div>
                                    <div class="small text-muted">{{ $booking->created_at->format('H:i') }} WIB</div>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td class="text-start" data-order="{{ $bookingDateOrder }}">
                                @foreach($booking->details as $dt)
                                    @php
                                        if ($dt->room) {
                                            $dtRoomLabel = $dt->room->labelWithCapacity();
                                        } else {
                                            $dtRoomLabel = $dt->room_id ?? '-';
                                        }
                                        $dtRowClass = $loop->last ? '' : 'mb-2';
                                    @endphp
                                    <div class="{{ $dtRowClass }}">
                                        <div class="fw-semibold text-nowrap">{{ $dtRoomLabel }}</div>
                                        <div class="small text-muted text-nowrap">({{ \App\Support\DateFormatter::shortDate($dt->start_datetime) }}, {{ $dt->start_datetime->format('H:i') }}-{{ $dt->end_datetime->format('H:i') }})</div>
                                    </div>
                                @endforeach
                            </td>
                            <td class="text-start text-nowrap">
                                @forelse($booking->details as $dt)
                                    @php
                                        $dStatusVal = $dt->statusValue();
                                        $dtRowClass = $loop->last ? '' : 'mb-2';
                                        if ($dStatusVal === \App\Enums\BookingDetailStatus::APPROVED->value) {
                                            $dtStatusText = 'Diterima';
                                            $dtStatusClass = 'text-success';
                                        } elseif ($dStatusVal === \App\Enums\BookingDetailStatus::REJECTED->value) {
                                            $dtStatusText = 'Ditolak';
                                            $dtStatusClass = 'text-danger';
                                        } elseif ($dStatusVal === \App\Enums\BookingDetailStatus::CANCELLED->value) {
                                            $dtStatusText = 'Dibatalkan';
                                            $dtStatusClass = 'text-secondary';
                                        } elseif ($statusVal === \App\Enums\BookingStatus::CANCELLED->value) {
                                            $dtStatusText = 'Dibatalkan';
                                            $dtStatusClass = 'text-secondary';
                                        } elseif ($statusVal === \App\Enums\BookingStatus::REJECTED->value) {
                                            $dtStatusText = 'Ditolak';
                                            $dtStatusClass = 'text-danger';
                                        } elseif ($statusVal === \App\Enums\BookingStatus::PENDING_KALAB->value) {
                                            $dtStatusText = 'Menunggu Kalab';
                                            $dtStatusClass = 'text-primary';
                                        } elseif ($statusVal === \App\Enums\BookingStatus::PENDING_KAPRODI->value) {
                                            $dtStatusText = 'Menunggu Kaprodi';
                                            $dtStatusClass = 'text-dark';
                                        } else {
                                            $dtStatusText = 'Menunggu';
                                            $dtStatusClass = 'text-dark';
                                        }
                                    @endphp
                                    <div class="{{ $dtRowClass }}">
                                        <div class="fw-semibold text-nowrap {{ $dtStatusClass }}">{{ $dtStatusText }}</div>
                                        <div class="small invisible user-select-none" aria-hidden="true">&nbsp;</div>
                                    </div>
                                @empty
                                    <span class="fw-semibold text-secondary">{{ $booking->status_label }}</span>
                                @endforelse
                            </td>
                            <td class="text-start text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('bookings.show', $booking) }}">Detail</a>
                                    @if($canChange)
                                        <a class="btn btn-sm btn-outline-warning" href="{{ route('bookings.change', $booking) }}" title="Ubah Jadwal" aria-label="Ubah Jadwal">
                                            @include('partials.icon', ['name' => 'edit'])
                                        </a>
                                    @endif
                                    @if($canCancel)
                                        <form method="post" action="{{ route('bookings.cancel', $booking) }}" class="d-inline m-0 p-0" data-confirm="Apakah Anda yakin ingin membatalkan peminjaman ini?">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Batal</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    const table = window.initAppDataTable('#bookingsTable', {
        order: [[2, 'desc']],
        columnDefs: [
            { orderable: false, targets: [1, 4, 5] }
        ]
    }, function(rowNode) {
        if (!window.matchesPeriodAndRoomFilter(rowNode, '#bookingPeriodFilter', '#bookingRoomFilter')) {
            return false;
        }

        const statusVal = $('#bookingStatusFilter').val();
        if (statusVal !== '') {
            const rowStatus = rowNode.getAttribute('data-status') || '';
            const detailStatuses = (rowNode.getAttribute('data-detail-statuses') || '').split(',').filter(Boolean);
            if (statusVal === '2' || statusVal === '3') {
                if (!detailStatuses.includes(statusVal) && rowStatus !== statusVal) {
                    return false;
                }
            } else if (rowStatus !== statusVal) {
                return false;
            }
        }

        return true;
    });

    window.bindPeriodRoomTableFilters(table, {
        periodId: '#bookingPeriodFilter',
        roomId: '#bookingRoomFilter',
        extraFilterIds: ['#bookingStatusFilter'],
        resetBtnId: '#btnResetBookingFilter'
    });
});
</script>
@endpush
