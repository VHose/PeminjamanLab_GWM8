<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perampingan skema:
 *  - user             : hapus email_verified_at (verifikasi email sudah dicek lewat temporary_user)
 *  - temporary_user   : tanpa id & updated_at; PK = created_at; hapus kolom turunan (expires_at, last_sent_at)
 *  - user_role        : hanya user_id, role_id, start_date, end_date dengan PK komposit (user_id, role_id)
 *  - booking          : hapus parent_booking_id & type
 *  - schedule_session : hapus created_at & updated_at yang tidak terpakai
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->dropEmailVerifiedAt();
        $this->rebuildTemporaryUser();
        $this->rebuildUserRole();
        $this->dropBookingParentAndType();
        $this->dropScheduleSessionTimestamps();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('schedule_session', 'created_at')) {
            Schema::table('schedule_session', function (Blueprint $table) {
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('user', 'email_verified_at')) {
            Schema::table('user', function (Blueprint $table) {
                $table->timestamp('email_verified_at')->nullable()->after('email');
            });
            DB::table('user')->update(['email_verified_at' => now()]);
        }

        if (! Schema::hasColumn('booking', 'type')) {
            Schema::table('booking', function (Blueprint $table) {
                $table->unsignedTinyInteger('type')->default(0)->after('user_id');
            });
        }
        if (! Schema::hasColumn('booking', 'parent_booking_id')) {
            Schema::table('booking', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_booking_id')->nullable()->after('user_id');
                $table->foreign('parent_booking_id')->references('id')->on('booking')->nullOnDelete();
            });
        }

        $this->withoutForeignKeyChecks(function (): void {
            $roles = Schema::hasTable('user_role') ? DB::table('user_role')->get() : collect();
            Schema::dropIfExists('user_role');
            Schema::create('user_role', function (Blueprint $table) {
                $table->id();
                $table->string('user_id', 10);
                $table->unsignedTinyInteger('role_id');
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'role_id']);
                $table->index(['role_id', 'start_date', 'end_date']);
                $table->foreign('user_id')->references('id')->on('user')->cascadeOnUpdate()->cascadeOnDelete();
                $table->foreign('role_id')->references('id')->on('role')->cascadeOnUpdate()->restrictOnDelete();
            });
            foreach ($roles as $row) {
                DB::table('user_role')->insert([
                    'user_id' => $row->user_id,
                    'role_id' => $row->role_id,
                    'start_date' => $row->start_date,
                    'end_date' => $row->end_date,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $temps = Schema::hasTable('temporary_user') ? DB::table('temporary_user')->get() : collect();
            Schema::dropIfExists('temporary_user');
            Schema::create('temporary_user', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('email', 70)->unique();
                $table->string('phone', 15)->nullable();
                $table->string('pic_or_instansi', 100);
                $table->string('password', 100);
                $table->string('ip_address', 45);
                $table->timestamp('last_sent_at');
                $table->timestamp('expires_at');
                $table->timestamps();

                $table->index(['ip_address', 'created_at']);
                $table->index('expires_at');
            });
            foreach ($temps as $row) {
                $created = \Illuminate\Support\Carbon::parse($row->created_at);
                DB::table('temporary_user')->insertOrIgnore([
                    'name' => $row->name,
                    'email' => $row->email,
                    'phone' => $row->phone,
                    'pic_or_instansi' => $row->pic_or_instansi,
                    'password' => $row->password,
                    'ip_address' => $row->ip_address,
                    'last_sent_at' => $created,
                    'expires_at' => $created->copy()->addHours(24),
                    'created_at' => $created,
                    'updated_at' => $created,
                ]);
            }
        });
    }

    private function dropEmailVerifiedAt(): void
    {
        if (Schema::hasColumn('user', 'email_verified_at')) {
            Schema::table('user', function (Blueprint $table) {
                $table->dropColumn('email_verified_at');
            });
        }
    }

    private function rebuildTemporaryUser(): void
    {
        $rows = Schema::hasTable('temporary_user') ? DB::table('temporary_user')->get() : collect();

        $this->withoutForeignKeyChecks(function () use ($rows): void {
            Schema::dropIfExists('temporary_user');

            Schema::create('temporary_user', function (Blueprint $table) {
                $table->dateTime('created_at', 6)->primary();
                $table->string('name', 100);
                $table->string('email', 70)->unique();
                $table->string('phone', 15)->nullable();
                $table->string('pic_or_instansi', 100);
                $table->string('password', 100);
                $table->string('ip_address', 45);

                $table->index(['ip_address', 'created_at']);
            });

            foreach ($rows as $row) {
                $ts = \Illuminate\Support\Carbon::parse($row->created_at)->format('Y-m-d H:i:s.u');
                while (DB::table('temporary_user')->where('created_at', $ts)->exists()) {
                    $ts = \Illuminate\Support\Carbon::parse($ts)->addMicrosecond()->format('Y-m-d H:i:s.u');
                }
                DB::table('temporary_user')->insertOrIgnore([
                    'created_at' => $ts,
                    'name' => $row->name,
                    'email' => $row->email,
                    'phone' => $row->phone,
                    'pic_or_instansi' => $row->pic_or_instansi,
                    'password' => $row->password,
                    'ip_address' => $row->ip_address,
                ]);
            }
        });
    }

    private function rebuildUserRole(): void
    {
        $rows = Schema::hasTable('user_role') ? DB::table('user_role')->get() : collect();

        $this->withoutForeignKeyChecks(function () use ($rows): void {
            Schema::dropIfExists('user_role');

            Schema::create('user_role', function (Blueprint $table) {
                $table->string('user_id', 10);
                $table->unsignedTinyInteger('role_id');
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();

                $table->primary(['user_id', 'role_id']);
                $table->index(['role_id', 'start_date', 'end_date']);

                $table->foreign('user_id')->references('id')->on('user')
                    ->cascadeOnUpdate()->cascadeOnDelete();
                $table->foreign('role_id')->references('id')->on('role')
                    ->cascadeOnUpdate()->restrictOnDelete();
            });

            foreach ($rows as $row) {
                DB::table('user_role')->insertOrIgnore([
                    'user_id' => $row->user_id,
                    'role_id' => $row->role_id,
                    'start_date' => $row->start_date,
                    'end_date' => $row->end_date,
                ]);
            }
        });
    }

    private function dropBookingParentAndType(): void
    {
        if (Schema::hasColumn('booking', 'parent_booking_id')) {
            $this->withoutForeignKeyChecks(function (): void {
                Schema::table('booking', function (Blueprint $table) {
                    $table->dropForeign(['parent_booking_id']);
                });
                Schema::table('booking', function (Blueprint $table) {
                    $table->dropColumn('parent_booking_id');
                });
            });
        }

        if (Schema::hasColumn('booking', 'type')) {
            Schema::table('booking', function (Blueprint $table) {
                $table->dropColumn('type');
            });
        }
    }

    private function dropScheduleSessionTimestamps(): void
    {
        $cols = array_values(array_filter([
            Schema::hasColumn('schedule_session', 'created_at') ? 'created_at' : null,
            Schema::hasColumn('schedule_session', 'updated_at') ? 'updated_at' : null,
        ]));

        if (! empty($cols)) {
            Schema::table('schedule_session', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }

    private function withoutForeignKeyChecks(callable $callback): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        }

        try {
            $callback();
        } finally {
            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON;');
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
            }
        }
    }
};
