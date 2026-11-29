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
    Schema::create('move_evals', function (Blueprint $table) {
        $table->id();
        $table->foreignId('analysis_id')->constrained()->cascadeOnDelete();
        $table->unsignedInteger('ply');
        $table->string('san');
        $table->string('uci');
        $table->string('fen_before');
        $table->integer('eval_cp')->nullable();
        $table->integer('mate_in')->nullable();
        $table->string('best_move')->nullable();
        $table->text('pv')->nullable();
        $table->float('win_drop')->default(0);
        $table->string('label')->nullable(); // inaccuracy, mistake, blunder
        $table->timestamps();

        $table->unique(['analysis_id', 'ply']); // Chống trùng lặp khi retry job
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('move_evals');
    }
};
