<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    protected $connection = 'crm';
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_quotes', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by'); 
            $table->integer('updated_by')->nullable();
            $table->timestamps(); //otomatis buat created_at dan updated_at
            $table->integer('employee_id');
            $table->integer('customer_id');
            $table->integer('work_location_id');
            $table->string('opportunity_id_crm');
            $table->string('quote_number_id_crm');
            $table->string('quote_id_crm');
            $table->string('quote_no_crm');
            $table->string('quote_name_crm');
            $table->string('quote_description');
            $table->string('business_type');
            $table->string('transaction_type');
            $table->string('transaction_sub_type');
            $table->string('service_category');
            $table->string('job_type');
            $table->string('topic');
            $table->string('material_group')->nullable();
            $table->string('currency');
            $table->string('serial_number')->nullable();
            $table->decimal('total_cogs',15,2)->nullable();
            $table->decimal('total_bottom_price',15,2)->nullable();
            $table->decimal('total_standard_price',15,2)->nullable();
            $table->decimal('total_sales_price',15,2)->nullable();
            $table->decimal('total_tax',15,2)->nullable();
            $table->decimal('total_extended_amount',15,2)->nullable();
            $table->float('total_discount')->nullable();
            $table->float('total_gp_margin_sales_price')->nullable();
            $table->float('total_gp_margin_standard_price')->nullable();
            $table->float('total_gp_margin_bottom_price')->nullable();
            $table->text('approval_process_sales_price')->nullable();
            $table->string('quote_status_crm');
            $table->string('quote_status_reason_crm');
            $table->string('latest_status');
            $table->integer('approval_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('trx_quotes');
    }
};
