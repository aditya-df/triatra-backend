<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public $connection = "vicon";
    public function up(): void
    {
        Schema::connection($this->connection)->table('trx_vin_lines', function (Blueprint $table) {
            //
            $table->string('ref_doc_item')->nullable(true);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->table('trx_vin_lines', function (Blueprint $table) {
            //
            $table->string('ref_doc_item')->nullable(true);
        });
    }
};
