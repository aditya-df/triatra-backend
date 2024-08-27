<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    protected $connection = 'vicon';
    public function up(): void
    {
        Schema::connection($this->connection)->table('trx_vin_headers', function (Blueprint $table) {
            $table->string('currency', 3)->default('USD')->nullable(false);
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
