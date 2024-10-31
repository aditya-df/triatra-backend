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
        Schema::connection($this->connection)->create('trx_pcr_products', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('pcr_id');
            $table->foreign('pcr_id')->references('id')->on('trx_pcrs');
            $table->unsignedInteger('quote_product_id');
            $table->foreign('quote_product_id')->references('id')->on('trx_quote_products');
            $table->float('gp_margin_standard_price');
            $table->decimal('gp_margin_bottom_price', 15, 2);
            $table->decimal('standard_price', 15, 2);
            $table->decimal('cogs', 15, 2);
            $table->decimal('bottom_price', 15, 2);
            $table->string('integration_status')->nullable();
            $table->string('pcr_product_crm_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('trx_pcr_products');
    }
};
