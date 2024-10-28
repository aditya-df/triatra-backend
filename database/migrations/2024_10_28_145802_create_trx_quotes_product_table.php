<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */

    protected $connection = 'crm';
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_quote_products', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->integer('created_by')->nullable();
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('quote_id');
            $table->foreign('quote_id')->references('id')->on('trx_quotes');
            $table->string('product_name');
            $table->string('part_number');
            $table->string('material_type');
            $table->string('storage_location');
            $table->string('customer_material_number');
            $table->string('description');
            $table->string('quote_product_id');
            $table->string('quote_product_reference');
            $table->string('sales_price')->nullable();
            $table->integer('quantity');
            $table->decimal('amount', 15, 2)->nullable();
            $table->decimal('tax', 15, 2)->nullable();
            $table->decimal('extended_amount', 15, 2)->nullable();
            $table->decimal('standard_prices', 15, 2)->nullable();
            $table->decimal('discount', 15, 2)->nullable();
            $table->decimal('cogs', 15, 2)->nullable();
            $table->decimal('bottom_price', 15, 2)->nullable();
            $table->dateTime('pricing_date')->nullable();
            $table->decimal('gp_margin_sales_price', 15, 2)->nullable();
            $table->decimal('gp_margin_standard_price', 15, 2)->nullable();
            $table->decimal('gp_margin_bottom_price', 15, 2)->nullable();
            $table->string('material_group_product');
            $table->string('currency_product');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('trx_quote_products');
    }
};
