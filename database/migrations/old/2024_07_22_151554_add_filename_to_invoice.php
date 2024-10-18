<?php
 
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
protected $connection = 'vicon';
    public function up(): void
    {
        Schema::connection($this->connection)->table('trx_po_invoices', function (Blueprint $table) {
            $table->string('filename')->nullable(false);
        });
    }
 
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->table('trx_po_invoices', function (Blueprint $table) {
            //
        });
    }
};