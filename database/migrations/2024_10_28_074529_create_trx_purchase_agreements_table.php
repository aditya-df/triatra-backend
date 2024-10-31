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
            $table->string('agreement_number')->nullable();
            $table->date('request_date')->nullable();
            $table->text("type_payment")->nullable();
            $table->decimal("down_payment",15,2)->nullable();
            $table->text("remark_delivery")->nullable();
            $table->enum("pjb_type", ["Customer", "Triatra"])->nullable();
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

            $table->foreignId('customer_id')->nullable();
            $table->foreign('customer_id')->references('id')->on('customer.ms_customers');
            $table->foreignId('quote_id')->nullable();
            $table->foreign('quote_id')->references('id')->on('trx_quotes');
            $table->foreignId('approval_id')->nullable();
            $table->foreign('approval_id')->references('id')->on('main.trx_approvals');
            $table->integer('created_by')->nullable();
            $table->integer('updated_by')->nullable();
            $table->timestamps();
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
