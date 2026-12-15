<?php

namespace App\Console\Commands;

use App\Models\TemporaryUser;
use Illuminate\Console\Command;

class PurgeExpiredUnverifiedUsers extends Command
{
    protected $signature = 'users:purge-unverified';

    protected $description = 'Hapus otomatis data pendaftar visitor belum terverifikasi yang melewati batas waktu 24 jam.';

    public function handle(): int
    {
        $total = TemporaryUser::purgeExpired();

        $this->info("Berhasil menghapus {$total} data pendaftar belum terverifikasi (>24 jam).");

        return self::SUCCESS;
    }
}
