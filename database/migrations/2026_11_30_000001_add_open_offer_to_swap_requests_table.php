<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// pieprasītājs var neizvēlēties savu grāmatu - tad īpašnieks izvēlas no viņa bibliotēkas
// open_offer = true, offered_book_id paliek null kamēr īpašnieks nav izvēlējies
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('swap_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('offered_book_id')->nullable()->change();
            $table->boolean('open_offer')->default(false)->after('wanted_book_id');
        });
    }

    public function down(): void
    {
        Schema::table('swap_requests', function (Blueprint $table) {
            $table->dropColumn('open_offer');
        });
    }
};
