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
            $table->decimal('sales_price',15,2);
            $table->integer('quantity');
            $table->decimal('amount',15,2);
            $table->decimal('tax',15,2);
            $table->decimal('extended_amount',15,2);
            $table->decimal('standard_prices',15,2);
            $table->float('discount');
            $table->decimal('cogs',15,2);
            $table->decimal('bottom_price',15,2);
            $table->datetime('pricing_date');
            $table->float('gp_margin_sales_price');
            $table->float('gp_margin_standard_price');
            $table->float('gp_margin_bottom_price');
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
