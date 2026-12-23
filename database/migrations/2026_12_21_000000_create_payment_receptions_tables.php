<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_receptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->default(1)->constrained();
            $table->foreignId('client_id')->constrained()->onDelete('restrict');
            $table->foreignId('service_order_id')->nullable()->constrained()->onDelete('restrict');
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();

            $table->decimal('amount', 12, 2);
            $table->string('method', 50)->default('Efectivo');
            $table->date('payment_date');
            $table->string('status', 30)->default('recibido');

            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('received_position')->nullable();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();

            $table->boolean('amount_matches')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('irregularity_note')->nullable();
            $table->timestamp('irregularity_registered_at')->nullable();

            $table->foreignId('irregularity_resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('irregularity_resolved_at')->nullable();
            $table->text('resolution_note')->nullable();

            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();

            $table->timestamps();

            $table->index(['branch_id', 'status']);
        });

        Schema::create('payment_reception_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_reception_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('position')->nullable();
            $table->string('signature_path');
            $table->timestamp('signed_at')->nullable();
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reception_signatures');
        Schema::dropIfExists('payment_receptions');
    }
};
