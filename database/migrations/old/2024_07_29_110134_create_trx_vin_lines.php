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
    protected $connection = 'vicon';
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_vin_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by');
            $table->timestamps();
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('trx_vin_headers_id');
            $table->foreign('trx_vin_headers_id')->references('id')->on('trx_vin_headers');
            $table->decimal('qty')->nullable(false)->default(0);
            $table->string('uom',10)->nullable(false)->default('');
            $table->decimal('amount',10)->nullable(false)->default(0);
            $table->string('material_no',255)->nullable(false)->default('');
            $table->string('reference',255)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_vin_lines');
    }
};