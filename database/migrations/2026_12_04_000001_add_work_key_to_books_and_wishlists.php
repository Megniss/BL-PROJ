<?php

use App\Support\WorkKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// work_key - pēc tā grupē vienādas grāmatas, arī ja nosaukums uzrakstīts citādi
// esošajām rindām sākumā nosaukums|autors, tāpat kā līdz šim
return new class extends Migration
{
    public function up(): void
    {
        foreach (['books', 'wishlists'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('work_key')->nullable()->index();
            });

            DB::table($table)->orderBy('id')->select('id', 'title', 'author')->chunk(500, function ($rows) use ($table) {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)
                        ->update(['work_key' => WorkKey::plain($row->title, $row->author)]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['books', 'wishlists'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex(['work_key']);
                $t->dropColumn('work_key');
            });
        }
    }
};
