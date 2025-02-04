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
            $table->string('quote_product_id_crm');
            $table->string('quote_product_reference');
            $table->string('material_group_product');
            $table->string('currency_product');
            $table->integer('quantity');
            $table->string('customer_material_number')->nullable();
            $table->string('product_description')->nullable();
            $table->string('serial_number_product')->nullable();
            $table->decimal('cogs',15,2)->nullable();
            $table->decimal('bottom_price',15,2)->nullable();
            $table->decimal('standard_price',15,2)->nullable();
            $table->decimal('sales_price',15,2)->nullable();
            $table->decimal('amount_bottom_price',15,2)->nullable();
            $table->decimal('amount_standard_price',15,2)->nullable();
            $table->decimal('amount_sales_price',15,2)->nullable();
            $table->decimal('tax',15,2)->nullable();
            $table->decimal('extended_amount',15,2)->nullable();
            $table->float('gp_margin_standard_price')->nullable();
            $table->float('gp_margin_bottom_price')->nullable();
            $table->float('gp_margin_sales_price')->nullable();
            $table->float('discount')->nullable();
            $table->date('pricing_date')->nullable();
            $table->string('uom')->nullable();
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
