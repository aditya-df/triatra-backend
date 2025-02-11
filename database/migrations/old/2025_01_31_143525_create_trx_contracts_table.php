<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */

    protected $connection = 'crm';
    
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_contracts', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by')->unsigned();
            $table->integer('updated_by')->unsigned()->nullable();
            $table->timestamps();
            $table->integer('quote_id')->unsigned();
            $table->string('contract_number_header_crm_id', 255);
            $table->string('legal_contract_number', 255)->nullable();
            $table->string('legal_contract_document', 255)->nullable();
            $table->string('contract_name', 255);
            $table->string('business_type', 255);
            $table->string('transaction_type', 255);
            $table->string('transaction_sub_type', 255);
            $table->string('service_category', 255)->nullable();
            $table->string('currency', 255);
            $table->string('site_triatra', 255);
            $table->date('start_date')->nullable();
            $table->date('expired_date')->nullable();
            $table->integer('contract_period')->nullable();
            $table->date('last_billing_period')->nullable();
            $table->decimal('contract_target', 15, 2)->nullable();
            $table->integer('employee_id')->unsigned();
            $table->string('latest_status', 255);
            $table->integer('approval_id')->unsigned()->nullable();
            $table->string('contract_status', 255);
            $table->string('attachment_draft_contract', 255);
            $table->string('approval_process_contract', 255)->nullable();
            $table->string('integration_status', 255)->nullable();

            // Foreign keys Quote

            $table->foreign('quote_id')->references('id')->on('trx_quotes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_contracts');
    }
};
