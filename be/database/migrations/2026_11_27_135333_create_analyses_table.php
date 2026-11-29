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
    Schema::create('analyses', function (Blueprint $table) {
        $table->id();
        $table->foreignId('game_id')->constrained()->cascadeOnDelete();
        $table->string('status')->default('queued'); // queued, running, done, failed
        $table->unsignedTinyInteger('progress')->default(0);
        $table->string('engine_version')->default('Stockfish 19');
        $table->unsignedInteger('node_limit')->default(50000);
        $table->float('white_accuracy')->nullable();
        $table->float('black_accuracy')->nullable();
        $table->text('error')->nullable();
        $table->timestamp('finished_at')->nullable();
        $table->timestamps();
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analyses');
    }
};
