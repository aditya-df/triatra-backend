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
        Schema::connection($this->connection)->create('trx_spk_products', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('spk_id');
            $table->foreign('spk_id')->references('id')->on('trx_spks');
            $table->string('spk_product_crm_id');
            $table->unsignedInteger('quote_product_id');
            $table->foreign('quote_product_id')->references('id')->on('trx_quote_products');
            $table->integer('quantity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('trx_spk_product');
    }
};
