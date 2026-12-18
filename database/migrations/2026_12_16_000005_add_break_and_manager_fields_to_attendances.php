<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            // Usuario que capturó el registro (permite gestión de asistencias de terceros)
            $table->unsignedBigInteger('registered_by')->nullable()->after('branch_id')->index();

            // Break / comida (opcional, configurable)
            $table->dateTime('break_start_at')->nullable()->after('check_out_at');
            $table->dateTime('break_end_at')->nullable()->after('break_start_at');
            $table->unsignedInteger('break_minutes')->nullable()->after('break_end_at');

            $table->string('break_start_photo_path')->nullable();
            $table->string('break_start_signature_path')->nullable();
            $table->decimal('break_start_latitude', 10, 7)->nullable();
            $table->decimal('break_start_longitude', 10, 7)->nullable();
            $table->decimal('break_start_accuracy', 8, 2)->nullable();
            $table->string('break_start_ip', 45)->nullable();
            $table->string('break_start_device', 255)->nullable();

            $table->string('break_end_photo_path')->nullable();
            $table->string('break_end_signature_path')->nullable();
            $table->decimal('break_end_latitude', 10, 7)->nullable();
            $table->decimal('break_end_longitude', 10, 7)->nullable();
            $table->decimal('break_end_accuracy', 8, 2)->nullable();
            $table->string('break_end_ip', 45)->nullable();
            $table->string('break_end_device', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn([
                'registered_by',
                'break_start_at',
                'break_end_at',
                'break_minutes',
                'break_start_photo_path',
                'break_start_signature_path',
                'break_start_latitude',
                'break_start_longitude',
                'break_start_accuracy',
                'break_start_ip',
                'break_start_device',
                'break_end_photo_path',
                'break_end_signature_path',
                'break_end_latitude',
                'break_end_longitude',
                'break_end_accuracy',
                'break_end_ip',
                'break_end_device',
            ]);
        });
    }
};
