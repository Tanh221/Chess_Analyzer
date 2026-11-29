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
    Schema::table('games', function (Blueprint $table) {
        $table->string('opening_eco', 10)->nullable()->after('result');
        $table->string('opening_name', 150)->nullable()->after('opening_eco');
    });
}

public function down(): void
{
    Schema::table('games', function (Blueprint $table) {
        $table->dropColumn(['opening_eco', 'opening_name']);
    });
}
};
