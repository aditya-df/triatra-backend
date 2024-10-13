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
        Schema::connection($this->connection)->create('trx_po_invoices', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by'); 
            $table->timestamps(); //otomatis buat created_at dan updated_at
            $table->integer('updated_by')->nullable();
            $table->text('sharepoint_url');
            $table->string('po_no', 100);
            $table->string('invoice_no', 100);
            $table->timestamp('issued')->default(DB::raw('CURRENT_TIMESTAMP'));
            $table->timestamp('invoiced')->default(DB::raw('CURRENT_TIMESTAMP'));
            $table->string('consignment_no', 20);
            $table->string('material_number', 20);
            $table->text('description');
            $table->string('uom', 50);
            $table->decimal('qty_order');
            $table->decimal('qty_supp');
            $table->decimal('unit_price');
            $table->string('sales_type', 3);
            $table->decimal('total_price');
            
            $table->unique(['po_no', 'invoice_no', 'material_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('trx_igr_invoice');
    }
};
