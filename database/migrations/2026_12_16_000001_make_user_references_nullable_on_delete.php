<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Referencias a usuarios que deben sobrevivir al eliminar la cuenta:
     * al borrar un usuario sus registros históricos se conservan sin asignar.
     */
    private const REFERENCES = [
        ['service_orders', 'technician_id', true, false],
        ['service_orders', 'sales_rep_id', true, false],
        ['purchase_orders', 'requested_by', true, false],
        ['technical_visits', 'sales_rep_id', true, false],
        ['maintenance_schedules', 'technician_id', false, false],
        ['documents', 'uploaded_by', true, false],
        ['tasks', 'created_by', true, true],
    ];

    public function up(): void
    {
        foreach (self::REFERENCES as [$table, $column, $makeNullable]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropForeign([$column]);
            });

            if ($makeNullable) {
                Schema::table($table, function (Blueprint $blueprint) use ($column) {
                    $blueprint->unsignedBigInteger($column)->nullable()->change();
                });
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->foreign($column)->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::REFERENCES as [$table, $column, $makeNullable, $wasCascade]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropForeign([$column]);
            });

            if ($makeNullable) {
                Schema::table($table, function (Blueprint $blueprint) use ($column) {
                    $blueprint->unsignedBigInteger($column)->nullable(false)->change();
                });
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column, $wasCascade) {
                $foreign = $blueprint->foreign($column)->references('id')->on('users');
                if ($wasCascade) {
                    $foreign->cascadeOnDelete();
                }
            });
        }
    }
};
