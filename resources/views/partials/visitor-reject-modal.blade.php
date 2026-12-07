<div class="modal fade" id="sharedVisitorRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered text-start">
        <div class="modal-content">
            <form method="post" id="sharedVisitorRejectForm" action="">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Tolak Akun Visitor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Anda akan menolak pendaftaran akun berikut:</p>
                    <div class="p-2 rounded bg-light mb-3">
                        <div class="fw-bold" id="sharedRejectUserTitle">-</div>
                        <div class="small text-secondary" id="sharedRejectUserMeta">-</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Alasan Penolakan (Opsional)</label>
                        <textarea class="form-control" name="reason" id="sharedRejectReason" rows="2" placeholder="Contoh: Instansi tidak valid atau kontak tidak dapat dihubungi..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">Tolak Akun</button>
                </div>
            </form>
        </div>
    </div>
</div>
