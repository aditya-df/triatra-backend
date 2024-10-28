<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */

    protected $connection = 'crm';
    public function up(): void
    {
        Schema::connection($this->connection)->create('ms_gp_margins', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->integer('created_by')->nullable();
            $table->integer('updated_by')->nullable();
            $table->unsignedInteger('work_location_id');
            $table->foreign('work_location_id')->references('id')->on('main-db.ms_work_locations');
            $table->unsignedInteger('transaction_type_id');
            $table->foreign('transaction_type_id')->references('id')->on('ms_transaction_types');
            $table->float('gp_margin_standard_price');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->string('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('ms_gp_margins');
    }
};
