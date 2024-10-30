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
            $table->string('pcr_header_crm_id');
            $table->string('pcr_description');
            $table->string('attachment_pcr');
            $table->string('need_support_ho');
            $table->string('latest_status');
            $table->unsignedInteger('approval_id');
            $table->foreign('approval_id')->references('id')->on('main.trx_approvals')->nullable();
            $table->float('total_gp_margin_standard_price');
            $table->float('total_gp_margin_bottom_price');
            $table->decimal('total_standard_price', 15, 2);
            $table->decimal('total_cogs', 15, 2);
            $table->decimal('total_bottom_price', 15, 2);
            $table->date('valid_through');
            $table->string('leadtime');
            $table->text('leadtime_detail');
            $table->string('delivery_term');
            $table->text('delivery_term_detail');
            $table->string('warranty');
            $table->string('spesification');
            $table->text('spesification_detail');
            $table->string('detail_component_data');
            $table->text('scope_resp_company');
            $table->text('scope_resp_customer');
            $table->string('illustration');
            $table->string('calculation_price_file');
            $table->string('stripe_down_report_file');
            $table->string('integration_status')->nullable();
            $table->string('attachment')->nullable();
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
