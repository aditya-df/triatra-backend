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
        Schema::connection($this->connection)->create('trx_purchase_agreements', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('quote_id');
            $table->foreign('quote_id')->references('id')->on('trx_quotes');
            $table->integer('customer_id');
            $table->string('agreement_number');
            $table->date('request_date');
            $table->text("type_payment");
            $table->decimal("down_payment",15,2);
            $table->text("remark_delivery")->nullable();
            $table->enum("pjb_type", ["Customer", "Triatra"]);
            $table->decimal("penalty",15,2)->nullable();
            $table->decimal("voucher",15,2)->nullable();
            $table->text("note")->nullable();

            // untuk status pjb : In Progress, Pending by Sales Manager, etc.
            $table->string("latest_status")->default("In Progress");
            // untuk kebutuhan kolom input data penjual ketika request pjb
            $table->string("seller_name")->nullable();
            $table->text("seller_address")->nullable();
            $table->string("seller_province")->nullable();
            $table->string("seller_city")->nullable();
            $table->string("seller_district")->nullable();
            $table->string("seller_postal_code")->nullable();
            // end

            // untuk kebutuhan historical attachment document yang diupload oleh bc dan legal
            $table->string("pjb_customer")->nullable();
            $table->string("file_pjb_sign_bod")->nullable();
            $table->string("file_pjb_sign_customer")->nullable();
            // end

            $table->integer('approval_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_purchase_agreements');
    }
};
