<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->unsignedBigInteger('check_in_location_id')->nullable()->after('check_in_accuracy')->index();
            $table->unsignedBigInteger('check_out_location_id')->nullable()->after('check_out_accuracy')->index();
            $table->unsignedBigInteger('break_start_location_id')->nullable()->after('break_start_accuracy')->index();
            $table->unsignedBigInteger('break_end_location_id')->nullable()->after('break_end_accuracy')->index();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn([
                'check_in_location_id',
                'check_out_location_id',
                'break_start_location_id',
                'break_end_location_id',
            ]);
        });
    }
};
