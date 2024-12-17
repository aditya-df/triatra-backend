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
        Schema::connection($this->connection)->create('trx_addendums', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->unsignedInteger('purchase_agreement_id');
            $table->foreign('purchase_agreement_id')->references('id')->on('trx_purchase_agreements');
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->integer('customer_id');
            $table->string('latest_status');
            $table->string('agreement_number');
            $table->date('request_date');
            $table->string('seller_name');
            $table->text('seller_address');
            $table->string('seller_province');
            $table->string('seller_city');
            $table->string('seller_district');
            $table->string('seller_postal_code');
            $table->string("spesification");
            $table->string("sign_customer_1");
            $table->string("sign_customer_2")->nullable();
            $table->string("customer_position_1");
            $table->string("customer_position_2")->nullable();
            $table->text('type_payment');
            $table->text("type_payment_detail")->nullable();
            $table->boolean("is_down_payment")->nullable();
            $table->decimal('down_payment',15,2);
            $table->text("term_of_payment")->nullable();
            $table->string("type_warranty")->nullable();
            $table->text("warranty")->nullable();
            $table->decimal("total_payment",15,2);
            $table->string("payment_terms")->nullable();
            $table->text('remark_delivery')->nullable();
            $table->text('penalty')->nullable();
            $table->text('voucher')->nullable();
            $table->text('note')->nullable();
            $table->integer("total_quantity");
            $table->integer("leadtime_production");
            $table->text("reject_reason")->nullable();
            $table->integer('approval_id')->nullable();
            $table->string('pjb_customer')->nullable();
            $table->string('file_pjb_sign_bod')->nullable();
            $table->string('file_pjb_sign_customer')->nullable();
            $table->string("file_purchase_order")->nullable();
            $table->string("file_prelim")->nullable();
            $table->string("file_quotation")->nullable();
            $table->integer('queue')->default(1);
            $table->unsignedInteger("rev_addm_id")->nullable();
            $table->foreign("rev_addm_id")->references("id")->on("trx_addendums");
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_addendums');
    }
};
