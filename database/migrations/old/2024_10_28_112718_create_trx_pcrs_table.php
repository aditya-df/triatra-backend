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
        Schema::connection($this->connection)->create('trx_pcrs', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('quote_id');
            $table->foreign('quote_id')->references('id')->on('trx_quotes');
            $table->string('pcr_header_id_crm');
            $table->string('need_support_ho');
            $table->string('pcr_description')->nullable();
            $table->decimal('total_cogs',15,2)->nullable();
            $table->decimal('total_bottom_price',15,2)->nullable();
            $table->decimal('total_standard_price',15,2)->nullable();
            $table->decimal('total_gp_margin_bottom_price',15,2)->nullable();
            $table->decimal('total_gp_margin_standard_price',15,2)->nullable();
            $table->date('valid_through')->nullable();
            $table->string('leadtime')->nullable();
            $table->text('leadtime_detail')->nullable();
            $table->string('delivery_term')->nullable();
            $table->text('delivery_term_detail')->nullable();
            $table->string('warranty')->nullable();
            $table->string('specification')->nullable();
            $table->text('specification_detail')->nullable();
            $table->text('detail_component_data')->nullable();
            $table->text('scope_resp_company')->nullable();
            $table->text('scope_resp_customer')->nullable();
            $table->string('illustration')->nullable();
            $table->string('calculation_price_file')->nullable();
            $table->string('stripe_down_report_file')->nullable();
            $table->string('integration_status')->nullable();
            $table->string('latest_status');
            $table->integer('approval_id')->nullable();
            $table->string('attachment_pcr')->nullable();
            $table->string('attachment_quote_lembar_2')->nullable();
            $table->string('pcr_approval_remarks')->nullable();
            $table->integer('contract_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('trx_pcr');
    }
};
