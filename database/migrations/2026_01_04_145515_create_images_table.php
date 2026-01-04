<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table) {
             $table->id();
            $table->uuid('upload_id')->unique();
            $table->string('original_path');
            $table->string('variant_256_path')->nullable();
            $table->string('variant_512_path')->nullable();
            $table->string('variant_1024_path')->nullable();
            $table->unsignedInteger('original_width')->nullable();
            $table->unsignedInteger('original_height')->nullable();
            $table->string('format', 10)->nullable();
            $table->timestamps();

            $table->foreign('upload_id')
                  ->references('id')
                  ->on('uploads')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
