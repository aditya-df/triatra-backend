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
        Schema::connection($this->connection)->create('trx_addendum_products', function (Blueprint $table) {
            $table->increments("id");
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('quote_product_id');
            $table->foreign('quote_product_id')->references('id')->on('trx_quote_products');
            $table->unsignedInteger('addendum_id');
            $table->foreign('addendum_id')->references('id')->on('trx_addendums');
            $table->date('estimate_delivery');
            $table->date("start_production");
            $table->integer("quantity");
            $table->text("location_delivery");
            $table->integer("address_postal_code");
            $table->string("incoterm");
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_addendum_products');
    }
};
