<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Order history, order details, reorder and sales statistics look up orders by
 * user and items by order/product. The legacy tables had no index on these
 * columns, so every lookup scanned the whole table.
 */
return new class extends Migration
{
    private const INDEXES = [
        ['orders', ['user_id', 'created_at'], 'orders_user_created_index'],
        ['items', ['order_id'], 'items_order_id_index'],
        ['items', ['product_id'], 'items_product_id_index'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $columns, $name]) {
            if (!Schema::hasTable($table) || !Schema::hasColumns($table, $columns)
                || $this->leadingColumnIndexed($table, $columns[0])) {
                continue;
            }

            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, , $name]) {
            if (Schema::hasTable($table) && $this->indexNamed($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
            }
        }
    }

    private function leadingColumnIndexed(string $table, string $column): bool
    {
        return collect(Schema::getIndexes($table))
            ->contains(fn (array $index) => ($index['columns'][0] ?? null) === $column);
    }

    private function indexNamed(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))
            ->contains(fn (array $index) => strtolower($index['name']) === strtolower($name));
    }
};
