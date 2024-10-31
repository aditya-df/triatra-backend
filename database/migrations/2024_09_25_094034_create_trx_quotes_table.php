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
            $table->string('quote_number_id');
            $table->string('quote_crm_id');
            $table->string('quote_number');
            $table->string('name');
            $table->string('business_type');
            $table->string('transaction_type');
            $table->string('transaction_sub_type');
            $table->string('service_category')->nullable();
            $table->string('job_type')->nullable();
            $table->decimal('total_sales_price',15,2)->nullable();
            $table->decimal('total_standard_price',15,2)->nullable();
            $table->float('total_discount')->nullable();
            $table->decimal('total_cogs',15,2)->nullable();
            $table->decimal('total_tax',15,2)->nullable();
            $table->decimal('total_amount',15,2)->nullable();
            $table->integer('employee_id')->nullable();
            $table->integer('customer_id')->nullable();
            $table->integer('work_location_id')->nullable();
            $table->string('opportunity_id');
            $table->string('topic');
            $table->string('approval_process')->nullable();
            $table->string('quote_status');
            $table->string('quote_status_reason');
            $table->string('latest_status');
            $table->float('total_gp_margin_sales_price')->nullable();
            $table->float('total_gp_margin_standard_price')->nullable();
            $table->float('total_gp_margin_bottom_price')->nullable();
            $table->string('total_bottom_price')->nullable();
            $table->string('material_group')->nullable(); 
            $table->integer('approval_id')->nullable();
            $table->string('currency');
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
