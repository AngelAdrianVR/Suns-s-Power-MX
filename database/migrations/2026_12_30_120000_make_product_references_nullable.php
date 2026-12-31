<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'service_order_items' => 'restrict',
        'purchase_order_items' => 'restrict',
        'stock_movements' => 'cascade',
    ];

    public function up(): void
    {
        foreach (array_keys($this->tables) as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['product_id']);
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('product_id')->nullable()->change();
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName => $onDelete) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['product_id']);
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('product_id')->nullable(false)->change();
            });

            Schema::table($tableName, function (Blueprint $table) use ($onDelete) {
                $table->foreign('product_id')->references('id')->on('products')->onDelete($onDelete);
            });
        }
    }
};
