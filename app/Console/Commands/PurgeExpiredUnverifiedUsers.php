<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PurgeExpiredUnverifiedUsers extends Command
{
    protected $signature = 'users:purge-unverified';

    protected $description = 'Hapus otomatis akun visitor belum terverifikasi yang melewati batas waktu 24 jam.';

    public function handle(): int
    {
        $deleted = User::purgeExpiredUnverifiedVisitors();

        $this->info("Berhasil menghapus {$deleted} akun belum terverifikasi (>24 jam).");

        return self::SUCCESS;
    }
}
