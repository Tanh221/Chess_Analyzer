<?php

namespace App\Http\Controllers;

use App\Jobs\AnalyzeGameJob;
use App\Models\Analysis;
use App\Models\Game;
use Illuminate\Http\Request;

class AnalysisController extends Controller
{
    public function store(Request $request, Game $game)
    {
        abort_if($game->user_id !== $request->user()->id, 403);

        // Chặn tạo trùng job nếu ván này đang phân tích dở
        $existing = $game->analyses()
            ->whereIn('status', ['queued', 'running'])
            ->latest()
            ->first();

        if ($existing) {
            return response()->json($existing, 200);
        }

        $validated = $request->validate([
            'node_limit' => ['nullable', 'integer', 'min:10000', 'max:500000'],
        ]);

        $analysis = $game->analyses()->create([
            'status' => 'queued',
            'progress' => 0,
            'engine_version' => 'Stockfish 19',
            'node_limit' => $validated['node_limit'] ?? 50000,
        ]);

        AnalyzeGameJob::dispatch($analysis);

        return response()->json($analysis, 201);
    }

    public function show(Request $request, Analysis $analysis)
    {
        abort_if($analysis->game->user_id !== $request->user()->id, 403);

        $analysis->load(['game', 'moveEvals']);

        return response()->json($analysis);
    }

    public function events(Request $request, Analysis $analysis)
    {
        abort_if($analysis->game->user_id !== $request->user()->id, 403);

        return response()->stream(function () use ($analysis) {
            set_time_limit(0);

            while (true) {
                if (connection_aborted()) {
                    break;
                }

                $analysis->refresh();

                echo "data: " . json_encode([
                    'status' => $analysis->status,
                    'progress' => $analysis->progress,
                    'error' => $analysis->error,
                ]) . "\n\n";

                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();

                if (in_array($analysis->status, ['done', 'failed'], true)) {
                    break;
                }

                sleep(1);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}