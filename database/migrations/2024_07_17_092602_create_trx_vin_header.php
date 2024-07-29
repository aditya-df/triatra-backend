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
        Schema::connection($this->connection)->create('trx_vin_header', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by');
            $table->timestamps();
            $table->integer('updated_by');
            $table->string('no_po', 100);
            $table->text('nama_vendor'); //still to be confirmed
            $table->timestamp('po_date')->default(DB::raw('CURRENT_TIMESTAMP'));
            $table->timestamp('invoice_date')->nullable();
            $table->timestamp('received_date')->nullable();
            $table->string('no_invoice',100);
            $table->string('bus_area',100);
            $table->string('status',10)->default('open');
            $table->string('tax',3);
            $table->string('no_document',100)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_vin_header');
    }
};
