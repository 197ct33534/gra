<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_activity_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->date('last_day')->nullable();
            $table->json('data')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_activity_state');
    }
};
