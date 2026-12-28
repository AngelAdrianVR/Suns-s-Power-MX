<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_order_material_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_order_id')->nullable();
            $table->unsignedBigInteger('service_order_breakdown_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name');
            $table->string('product_sku')->nullable();
            $table->string('action', 20);
            $table->decimal('previous_quantity', 10, 2)->nullable();
            $table->decimal('new_quantity', 10, 2)->nullable();
            $table->string('previous_unit', 20)->nullable();
            $table->string('new_unit', 20)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('context')->nullable();
            $table->timestamps();

            $table->foreign('service_order_id', 'mat_logs_order_fk')
                ->references('id')->on('service_orders')->cascadeOnDelete();
            $table->foreign('service_order_breakdown_id', 'mat_logs_breakdown_fk')
                ->references('id')->on('service_order_breakdowns')->nullOnDelete();
            $table->foreign('product_id', 'mat_logs_product_fk')
                ->references('id')->on('products')->nullOnDelete();
            $table->foreign('user_id', 'mat_logs_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index(['service_order_id', 'created_at'], 'mat_logs_order_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_material_logs');
    }
};
