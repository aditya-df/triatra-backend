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
            $table->string('bus_area')->default('0001')->nullable(false)->change();
            $table->string('tax')->default('M0')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->table('trx_vin_headers', function (Blueprint $table) {
            //
        });
    }
};
