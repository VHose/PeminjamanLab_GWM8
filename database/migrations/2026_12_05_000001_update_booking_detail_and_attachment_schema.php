<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('booking_attachment', 'stored_path')) {
            Schema::table('booking_attachment', function (Blueprint $table) {
                $table->string('stored_path', 180)->nullable()->after('original_name');
            });
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');

            Schema::create('booking_detail_tmp', function (Blueprint $table) {
                $table->unsignedBigInteger('booking_id');
                $table->string('room_id', 8);
                $table->date('booking_date');
                $table->time('start_time');
                $table->time('end_time');
                $table->unsignedTinyInteger('status')->default(0);

                $table->primary(['booking_id', 'room_id', 'booking_date', 'start_time']);

                $table->foreign('booking_id')->references('id')->on('booking')
                    ->cascadeOnUpdate()->cascadeOnDelete();
                $table->foreign('room_id')->references('id')->on('room')
                    ->cascadeOnUpdate()->restrictOnDelete();
            });

            DB::statement('INSERT INTO booking_detail_tmp (booking_id, room_id, booking_date, start_time, end_time, status) SELECT booking_id, room_id, booking_date, start_time, end_time, status FROM booking_detail');
            Schema::drop('booking_detail');
            Schema::rename('booking_detail_tmp', 'booking_detail');

            Schema::table('booking_detail', function (Blueprint $table) {
                $table->index(['room_id', 'booking_date', 'start_time', 'end_time'], 'booking_detail_conflict_idx');
            });

            DB::statement('PRAGMA foreign_keys = ON;');
        } elseif (in_array($driver, ['mysql', 'mariadb'])) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');

            Schema::table('booking_detail', function (Blueprint $table) {
                $table->dropForeign(['booking_id']);
                $table->dropForeign(['room_id']);
            });

            DB::statement('ALTER TABLE booking_detail DROP PRIMARY KEY, ADD PRIMARY KEY (booking_id, room_id, booking_date, start_time)');

            Schema::table('booking_detail', function (Blueprint $table) {
                $table->foreign('booking_id')->references('id')->on('booking')
                    ->cascadeOnUpdate()->cascadeOnDelete();
                $table->foreign('room_id')->references('id')->on('room')
                    ->cascadeOnUpdate()->restrictOnDelete();
            });

            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('booking_attachment', 'stored_path')) {
            Schema::table('booking_attachment', function (Blueprint $table) {
                $table->dropColumn('stored_path');
            });
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');

            Schema::create('booking_detail_tmp', function (Blueprint $table) {
                $table->unsignedBigInteger('booking_id');
                $table->string('room_id', 8);
                $table->date('booking_date');
                $table->time('start_time');
                $table->time('end_time');
                $table->unsignedTinyInteger('status')->default(0);

                $table->primary(['booking_id', 'booking_date', 'start_time']);

                $table->foreign('booking_id')->references('id')->on('booking')
                    ->cascadeOnUpdate()->cascadeOnDelete();
                $table->foreign('room_id')->references('id')->on('room')
                    ->cascadeOnUpdate()->restrictOnDelete();
            });

            DB::statement('INSERT INTO booking_detail_tmp (booking_id, room_id, booking_date, start_time, end_time, status) SELECT booking_id, room_id, booking_date, start_time, end_time, status FROM booking_detail');
            Schema::drop('booking_detail');
            Schema::rename('booking_detail_tmp', 'booking_detail');

            Schema::table('booking_detail', function (Blueprint $table) {
                $table->index(['room_id', 'booking_date', 'start_time', 'end_time'], 'booking_detail_conflict_idx');
            });

            DB::statement('PRAGMA foreign_keys = ON;');
        } elseif (in_array($driver, ['mysql', 'mariadb'])) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');

            Schema::table('booking_detail', function (Blueprint $table) {
                $table->dropForeign(['booking_id']);
                $table->dropForeign(['room_id']);
            });

            DB::statement('ALTER TABLE booking_detail DROP PRIMARY KEY, ADD PRIMARY KEY (booking_id, booking_date, start_time)');

            Schema::table('booking_detail', function (Blueprint $table) {
                $table->foreign('booking_id')->references('id')->on('booking')
                    ->cascadeOnUpdate()->cascadeOnDelete();
                $table->foreign('room_id')->references('id')->on('room')
                    ->cascadeOnUpdate()->restrictOnDelete();
            });

            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }
    }
};
