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
        Schema::connection($this->connection)->create('trx_contract_products', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by')->unsigned();
            $table->integer('updated_by')->unsigned()->nullable();
            $table->timestamps();
            $table->integer('contract_id')->unsigned();
            $table->integer('quote_product_id')->unsigned();
            $table->string('contract_product_number_crm_id', 255);
            $table->string('storage_location', 255);
            $table->string('material_group', 255);
            $table->string('product', 255);
            $table->string('brand', 255);
            $table->string('unit', 255);
            $table->string('customer_material_number', 255);
            $table->string('part_number_component', 255);
            $table->string('description', 255);
            $table->float('quantity');
            $table->integer('quantity_min');
            $table->integer('quantity_max');
            $table->string('product_type', 255);
            $table->float('working_hours');
            $table->float('working_period_per_month');
            $table->integer('manpower_resource');
            $table->decimal('cogs', 15, 2)->nullable();
            $table->decimal('bottom_price', 15, 2)->nullable();
            $table->decimal('standard_price', 15, 2)->nullable();
            $table->decimal('sales_price', 15, 2)->nullable();
            $table->decimal('amount_bottom_price', 15, 2)->nullable();
            $table->decimal('amount_standard_price', 15, 2)->nullable();
            $table->decimal('amount_sales_price', 15, 2)->nullable();
            $table->decimal('tax', 15, 2)->nullable();
            $table->decimal('extended_amount', 15, 2)->nullable();
            $table->float('gp_margin_standard_price')->nullable();
            $table->float('gp_margin_bottom_price')->nullable();
            $table->float('gp_margin_sales_price')->nullable();
            $table->float('discount')->nullable();
            $table->date('pricing_date')->nullable();

            // Foreign key
            $table->foreign('contract_id')->references('id')->on('trx_contracts');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_contract_products');
    }
};
