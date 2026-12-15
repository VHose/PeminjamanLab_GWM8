<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('booking', 'parent_booking_id')) {
            Schema::table('booking', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_booking_id')->nullable()->after('user_id');
                $table->foreign('parent_booking_id')->references('id')->on('booking')->nullOnDelete();
                $table->index('parent_booking_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('booking', 'parent_booking_id')) {
            Schema::table('booking', function (Blueprint $table) {
                $table->dropForeign(['parent_booking_id']);
                $table->dropIndex(['parent_booking_id']);
                $table->dropColumn('parent_booking_id');
            });
        }
    }
};
