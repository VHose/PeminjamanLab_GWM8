<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TENURE_ROLES = ['Kepala_Lab', 'Kepala_Prodi', 'Staf_Lab'];

    public function up(): void
    {
        $migratedRows = [];
        $now = now();

        if (Schema::hasTable('user_role')) {
            $hasPeriodId = Schema::hasColumn('user_role', 'period_id');
            $rolesById = DB::table('role')->pluck('name', 'id')->all();

            if ($hasPeriodId) {
                $existing = DB::table('user_role')
                    ->leftJoin('period', 'period.id', '=', 'user_role.period_id')
                    ->select([
                        'user_role.user_id',
                        'user_role.role_id',
                        'period.start_date as period_start',
                        'period.end_date as period_end',
                    ])
                    ->get();

                $grouped = [];
                foreach ($existing as $row) {
                    $key = $row->user_id . '|' . $row->role_id;
                    $roleName = $rolesById[$row->role_id] ?? '';
                    $needsTenure = in_array($roleName, self::TENURE_ROLES, true);

                    if (! isset($grouped[$key])) {
                        $grouped[$key] = [
                            'user_id' => $row->user_id,
                            'role_id' => $row->role_id,
                            'start_date' => null,
                            'end_date' => null,
                        ];
                    }

                    if ($needsTenure) {
                        $pStart = $row->period_start ?? now()->toDateString();
                        $pEnd = $row->period_end ?? now()->addMonths(6)->toDateString();

                        if ($grouped[$key]['start_date'] === null || $pStart < $grouped[$key]['start_date']) {
                            $grouped[$key]['start_date'] = $pStart;
                        }
                        if ($grouped[$key]['end_date'] === null || $pEnd > $grouped[$key]['end_date']) {
                            $grouped[$key]['end_date'] = $pEnd;
                        }
                    }
                }

                $migratedRows = array_values($grouped);
            } else {
                $existing = DB::table('user_role')->get();
                foreach ($existing as $row) {
                    $migratedRows[] = [
                        'user_id' => $row->user_id,
                        'role_id' => $row->role_id,
                        'start_date' => $row->start_date ?? null,
                        'end_date' => $row->end_date ?? null,
                    ];
                }
            }
        }

        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        }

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

            $table->foreign('user_id')->references('id')->on('user')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on('role')
                ->cascadeOnUpdate()->restrictOnDelete();
        });

        foreach ($migratedRows as $row) {
            DB::table('user_role')->insertOrIgnore([
                'user_id' => $row['user_id'],
                'role_id' => $row['role_id'],
                'start_date' => $row['start_date'],
                'end_date' => $row['end_date'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON;');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    public function down(): void
    {
        $existing = [];
        if (Schema::hasTable('user_role')) {
            $existing = DB::table('user_role')->select(['user_id', 'role_id'])->get();
        }
        $activePeriodId = DB::table('period')->where('is_active', true)->value('id')
            ?? DB::table('period')->orderByDesc('start_date')->value('id');

        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        }

        Schema::dropIfExists('user_role');

        Schema::create('user_role', function (Blueprint $table) {
            $table->string('user_id', 10);
            $table->unsignedTinyInteger('role_id');
            $table->unsignedSmallInteger('period_id')->nullable();

            $table->unique(['user_id', 'role_id', 'period_id']);
            $table->index(['period_id', 'role_id']);
            $table->index(['role_id', 'period_id']);

            $table->foreign('user_id')->references('id')->on('user')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on('role')
                ->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('period_id')->references('id')->on('period')
                ->cascadeOnUpdate()->restrictOnDelete();
        });

        foreach ($existing as $row) {
            DB::table('user_role')->insertOrIgnore([
                'user_id' => $row->user_id,
                'role_id' => $row->role_id,
                'period_id' => $activePeriodId,
            ]);
        }

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON;');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }
    }
};
