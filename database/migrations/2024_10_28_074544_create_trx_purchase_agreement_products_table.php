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
            $table->timestamps();
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('quote_product_id');
            $table->foreign('quote_product_id')->references('id')->on('trx_quote_products');
            $table->unsignedInteger('purchase_agreement_id');
            $table->foreign('purchase_agreement_id')->references('id')->on('trx_purchase_agreements');
            $table->date("start_production")->nullable();
            $table->date('estimate_delivery')->nullable();
            $table->integer("quantity");
            $table->text("location_delivery")->nullable();
            $table->integer("address_postal_code");
            $table->string("incoterm")->nullable();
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
