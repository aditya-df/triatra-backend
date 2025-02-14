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
        Schema::connection($this->connection)->create('trx_down_payment_products', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger("down_payment_id");
            $table->foreign("down_payment_id")->references("id")->on("trx_down_payments");
            $table->unsignedInteger("quote_product_id");
            $table->foreign("quote_product_id")->references("id")->on("trx_quote_products");
            $table->decimal("dp_amount",15,2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
