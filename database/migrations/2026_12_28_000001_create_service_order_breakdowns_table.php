<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_order_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status')->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('service_order_breakdown_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_order_breakdown_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->decimal('quantity', 10, 2)->default(0);
            $table->string('unit', 20)->default('pieza');
            $table->timestamps();

            $table->foreign('service_order_breakdown_id', 'breakdown_items_breakdown_fk')
                ->references('id')->on('service_order_breakdowns')->cascadeOnDelete();
            $table->foreign('product_id', 'breakdown_items_product_fk')
                ->references('id')->on('products')->nullOnDelete();
            $table->unique(['service_order_breakdown_id', 'product_id'], 'breakdown_items_product_unique');
        });

        Schema::create('service_order_breakdown_signatures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_order_breakdown_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('signer_name')->nullable();
            $table->string('position')->nullable();
            $table->string('signature_path');
            $table->timestamp('signed_at')->nullable();
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->foreign('service_order_breakdown_id', 'breakdown_signatures_breakdown_fk')
                ->references('id')->on('service_order_breakdowns')->cascadeOnDelete();
            $table->foreign('user_id', 'breakdown_signatures_user_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_breakdown_signatures');
        Schema::dropIfExists('service_order_breakdown_items');
        Schema::dropIfExists('service_order_breakdowns');
    }
};
