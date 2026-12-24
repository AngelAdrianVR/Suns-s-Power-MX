<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('payment_receptions', 'skips_management')) {
            Schema::table('payment_receptions', function (Blueprint $table) {
                $table->dropColumn('skips_management');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('payment_receptions', 'skips_management')) {
            Schema::table('payment_receptions', function (Blueprint $table) {
                $table->boolean('skips_management')->default(false)->after('method');
            });
        }
    }
};
