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
        Schema::connection($this->connection)->create('ms_vendors', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('created_by'); 
            $table->timestamps(); //otomatis buat created_at dan updated_at
            $table->integer('updated_by')->nullable();
            $table->string('vendor_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('ms_vendors');
    }
};
