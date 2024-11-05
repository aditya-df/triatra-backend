<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    protected  $connection = "crm";
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_addendums', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->unsignedInteger('purchase_agreement_id');
            $table->foreign('purchase_agreement_id')->references('id')->on('trx_purchase_agreements');
            $table->integer('created_by');
            $table->integer('updated_by')->nullable();
            $table->string('pjb_table');
            $table->string('field_table');
            $table->text('value');
            $table->integer('queue');

            //dokumen attachment untuk addendum
            $table->string("adm_pjb_sign_bod")->nullable();
            $table->string("adm_pjb_sign_customer")->nullable();
            // end

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_addendums');
    }
};
