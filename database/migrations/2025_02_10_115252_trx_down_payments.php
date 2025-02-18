<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_down_payments', function (Blueprint $table) {
            $table->increments('id');
            $table->string('po_no',255);
            $table->date("po_date");
            $table->decimal('dp',15,2);
            $table->decimal('vat',15,2);
            $table->decimal("dp_amount_total",15,2);
            $table->string("cust_group");
            $table->string("latest_status");
            $table->unsignedInteger('quote_id');
            $table->foreign('quote_id')->references('id')->on('trx_quotes');
            $table->unsignedInteger('ship_to_party');
            $table->foreign('ship_to_party')->references('id')->on('customer-db.ms_customers');
            $table->string('file_proforma_invoice')->nullable();
            $table->string('file_advance_invoice')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_down_payments');
    }
};
