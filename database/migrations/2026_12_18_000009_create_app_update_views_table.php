<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_update_views')) {
            return;
        }

        Schema::create('app_update_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_update_id')->constrained('app_updates')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['app_update_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_update_views');
    }
};
