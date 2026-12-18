<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registros de asistencia y control de jornada.
     * Un registro por colaborador y día laboral, con evidencia verificable
     * (fotografía, firma digital y geolocalización) de entrada y salida.
     */
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');

            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('check_out_at')->nullable();

            // Evidencia de entrada
            $table->string('check_in_photo_path')->nullable();
            $table->string('check_in_signature_path')->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->decimal('check_in_accuracy', 8, 2)->nullable();
            $table->string('check_in_ip', 45)->nullable();
            $table->string('check_in_device', 255)->nullable();

            // Evidencia de salida
            $table->string('check_out_photo_path')->nullable();
            $table->string('check_out_signature_path')->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->decimal('check_out_accuracy', 8, 2)->nullable();
            $table->string('check_out_ip', 45)->nullable();
            $table->string('check_out_device', 255)->nullable();

            // Resumen de jornada e incidencias
            $table->unsignedInteger('worked_minutes')->nullable();
            $table->unsignedInteger('overtime_minutes')->nullable();
            $table->boolean('is_late')->default(false);
            $table->boolean('left_early')->default(false);
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique(['user_id', 'work_date']);
            $table->index(['branch_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
