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
            $table->string('spk_header_crm_id');
            $table->string('spk_number');
            $table->string('status');
            $table->string('sro_Number');
            $table->string('sro_Status');
            $table->string('spk_reference');
            $table->string('attachment')->nullable();
            $table->string('integration_status')->nullable();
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
