<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */

    protected $connection = 'mtc';
    public function up(): void
    {
        Schema::connection($this->connection)->create('trx_temp_mtc_uploads', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by')->unsigned();
            $table->integer('updated_by')->unsigned()->nullable();
            $table->timestamps();
            $table->string('order_no');
            $table->string('site_code');
            $table->string('nrp');
            $table->string('activity_code');
            $table->string('activity_desc');
            $table->date('work_date');
            $table->time('time_start');
            $table->time('time_finish');
            $table->string('type');
            $table->string('used_token')->nullable();
            $table->string('error_status')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_temp_mtc_uploads');
    }
};
