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
        Schema::connection($this->connection)->create('trx_spks', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('quote_id');
            $table->foreign('quote_id')->references('id')->on('trx_quotes');
            $table->string('spk_header_id_crm');
            $table->string('spk_number_crm');
            $table->string('work_reference');
            $table->string('attachment_spk');
            $table->decimal('total_cogs',15,2);
            $table->decimal('total_standard_price',15,2);
            $table->decimal('total_sales_price',15,2);
            $table->decimal('total_tax',15,2);
            $table->decimal('total_extended_amount',15,2);
            $table->float('gp_margin_standard_price');
            $table->float('gp_margin_sales_price');
            $table->text('spk_description')->nullable();
            $table->string('sro_number_sap')->nullable();
            $table->string('sro_status_sap')->nullable();
            $table->string('latest_status');
            $table->string('integration_status')->nullable();
            $table->integer('approval_id');
            $table->string('spk_approval_remarks')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('trx_spk');
    }
};
