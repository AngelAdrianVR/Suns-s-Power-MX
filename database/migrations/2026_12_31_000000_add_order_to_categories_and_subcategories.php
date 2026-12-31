<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedInteger('order')->default(0)->after('name');
        });

        Schema::table('subcategories', function (Blueprint $table) {
            $table->unsignedInteger('order')->default(0)->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('subcategories', function (Blueprint $table) {
            $table->dropColumn('order');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('order');
        });
    }
};
