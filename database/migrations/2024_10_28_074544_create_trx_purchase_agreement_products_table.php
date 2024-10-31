<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    protected  $connection = "crm";
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_purchase_agreement_products', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('estimate_delivery')->nullable();
            $table->integer("quantity")->nullable();
            $table->string("term_of_payment")->nullable();
            $table->text("location_delivery")->nullable();
            $table->string("incoterm")->nullable();
            $table->foreignId('quote_product_id')->nullable();
            $table->foreign('quote_product_id')->references('id')->on('trx_quote_products');
            $table->foreignId('purchase_agreement_id')->nullable();
            $table->foreign('purchase_agreement_id')->references('id')->on('trx_purchase_agreements');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_purchase_agreement_products');
    }
};
