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
            $table->integer("leadtime_production");
            $table->text("reject_reason")->nullable();
            $table->text("term_of_payment")->nullable();
            $table->integer('approval_id')->nullable();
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
