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
            $table->string('product_type', 255)->nullable();
            $table->string('material_type', 255);
            $table->string('material_group', 255);
            $table->string('part_number', 255);
            $table->string('product_name', 255);
            $table->string('customer_material_number', 255)->nullable();
            $table->string('part_number_component', 255)->nullable();
            $table->string('brand', 255);
            $table->string('unit', 255);
            $table->string('product_description', 255)->nullable();
            $table->string('storage_location', 255);
            $table->float('quantity');
            $table->integer('quantity_min')->nullable();
            $table->integer('quantity_max')->nullable();
            $table->float('working_hours')->nullable();
            $table->float('working_period_per_month')->nullable();
            $table->integer('manpower_resource')->nullable();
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
            $table->string('integration_status', 255)->nullable();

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
