<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suggested_organizations', function (Blueprint $table) {
            $table->string('suggester_relationship')->nullable()->after('suggester_email');
            $table->text('traction')->nullable()->after('sites');
            $table->json('press_links')->nullable()->after('traction');
        });
    }

    public function down(): void
    {
        Schema::table('suggested_organizations', function (Blueprint $table) {
            $table->dropColumn(['suggester_relationship', 'traction', 'press_links']);
        });
    }
};
