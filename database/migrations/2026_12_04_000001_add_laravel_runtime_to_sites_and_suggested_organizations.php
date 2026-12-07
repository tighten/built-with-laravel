<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('laravel_runtime')->nullable()->after('url');
        });

        Schema::table('suggested_organizations', function (Blueprint $table) {
            $table->string('laravel_runtime')->nullable()->after('sites');
        });

        // Everything added or suggested before Laravel had Rust and Go runtimes is PHP
        DB::table('sites')->update(['laravel_runtime' => 'php']);
        DB::table('suggested_organizations')->update(['laravel_runtime' => 'php']);
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('laravel_runtime');
        });

        Schema::table('suggested_organizations', function (Blueprint $table) {
            $table->dropColumn('laravel_runtime');
        });
    }
};
