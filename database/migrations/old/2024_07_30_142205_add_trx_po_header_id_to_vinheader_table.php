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
        Schema::connection($this->connection)->table('trx_vin_headers', function (Blueprint $table) {
            //
            $table->unsignedInteger('trx_po_headers_id');
            $table->foreign('trx_po_headers_id')->references('id')->on('trx_po_headers');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->table('trx_vin_headers', function (Blueprint $table) {
            //
            $table->dropForeign(['trx_po_headers_id']);
            $table->dropColumn('trx_po_headers_id');
        });
    }
};
