<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ahp_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('c1_c2', 12, 6)->default(0.333333);
            $table->decimal('c1_c3', 12, 6)->default(3);
            $table->decimal('c2_c3', 12, 6)->default(5);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ahp_settings');
    }
};
