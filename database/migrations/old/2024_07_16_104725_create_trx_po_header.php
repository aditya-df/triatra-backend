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
        Schema::connection($this->connection)->create('trx_po_headers', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by'); 
            $table->timestamps(); //otomatis buat created_at dan updated_at
            $table->integer('updated_by')->nullable();
            $table->string('no_po');
            $table->unsignedInteger('vendor_id');
            $table->foreign('vendor_id')->references('id')->on('ms_vendors');
            $table->timestamp('po_date')->nullable(); //Still to be confirmed
            $table->timestamp('invoice_date')->nullable();
            $table->timestamp('received_date')->nullable();
            $table->string('movement_type', 3)->default('107');
            $table->string('status', 10)->default('open');
            $table->string('tagging_process')->default('InvoiceInregrated');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('trx_po_headers');
    }
};
