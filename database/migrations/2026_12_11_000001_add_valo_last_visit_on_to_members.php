<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VALO's Time: the day each member last opened the app, so the ranking only shows on their first visit of a
 * new week. Everybody counts as having visited today, so nobody sees it again in the week of this change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->date('valo_last_visit_on')->nullable();
        });
        DB::table('members')->update([
            'valo_last_visit_on' => CarbonImmutable::now((string) config('valo.ranking_timezone', 'Europe/Madrid'))->format('Y-m-d'),
        ]);
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropColumn('valo_last_visit_on');
        });
    }
};
