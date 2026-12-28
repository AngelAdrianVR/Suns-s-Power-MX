<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_order_breakdowns', function (Blueprint $table) {
            $table->string('public_token', 64)->nullable();
        });

        DB::table('service_order_breakdowns')
            ->whereNull('public_token')
            ->orderBy('id')
            ->pluck('id')
            ->each(function ($id) {
                DB::table('service_order_breakdowns')
                    ->where('id', $id)
                    ->update(['public_token' => Str::random(48)]);
            });

        Schema::table('service_order_breakdowns', function (Blueprint $table) {
            $table->unique('public_token');
        });
    }

    public function down(): void
    {
        Schema::table('service_order_breakdowns', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn('public_token');
        });
    }
};
