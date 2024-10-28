<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    
    protected $connection = 'crm';
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_quote_products', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->integer('created_by'); 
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
            $table->decimal('sales_price',15,2)->nullable();
            $table->integer('quantity');
            $table->decimal('amount',15,2)->nullable();
            $table->decimal('tax',15,2)->nullable();
            $table->decimal('extended_amount',15,2)->nullable();
            $table->decimal('standard_prices',15,2)->nullable();
            $table->float('discount')->nullable();
            $table->decimal('cogs',15,2)->nullable();
            $table->decimal('bottom_price',15,2)->nullable();
            $table->datetime('pricing_date')->nullable();
            $table->float('gp_margin_sales_price')->nullable();
            $table->float('gp_margin_standard_price')->nullable();
            $table->float('gp_margin_bottom_price')->nullable();
            $table->string('currency_product'); 
            $table->string('material_group_product')->nullable(); 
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
