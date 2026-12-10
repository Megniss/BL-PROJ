<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ziņojumi adminam - lietas, kas jāpārbauda (dublikāti, iestrēgušas apmaiņas, drošība, aizdomīgi lietotāji)
// key - viens ziņojums par vienu lietu, atkārtojoties palielina count
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('key')->unique();
            $table->json('data');
            $table->unsignedInteger('count')->default(1);
            $table->string('status')->default('open')->index();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('last_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_alerts');
    }
};
