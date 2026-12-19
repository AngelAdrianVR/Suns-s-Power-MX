<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('app_updates', 'category')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->string('category')->default('new')->after('version');
            });
        }

        if (! Schema::hasColumn('app_updates', 'summary')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->text('summary')->nullable()->after('category');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_updates', 'summary')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->dropColumn('summary');
            });
        }

        if (Schema::hasColumn('app_updates', 'category')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->dropColumn('category');
            });
        }
    }
};
