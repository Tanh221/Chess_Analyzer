<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\GameAnalyzer;
use App\Services\PgnParser;
use Illuminate\Http\Request;

class GameController extends Controller
{
    public function index(Request $request)
    {
        $games = $request->user()
            ->games()
            ->with(['analyses' => fn ($q) => $q->latest()->limit(1)])
            ->latest()
            ->paginate(1000);

        return response()->json($games);
    }

    public function store(Request $request, GameAnalyzer $analyzer)
    {
        $validated = $request->validate([
            'pgn' => ['required', 'string', 'max:100000'],
        ]);

        $pgn = trim($validated['pgn']);
        $moves = PgnParser::extractMoves($pgn);

        if (count($moves) === 0) {
            return response()->json([
                'message' => 'PGN không hợp lệ hoặc không chứa nước đi nào.',
            ], 422);
        }

        $headers = PgnParser::extractHeaders($pgn);
        $openingInfo = $analyzer->detectOpening($moves, $pgn);

        $game = $request->user()->games()->create([
            'pgn' => $pgn,
            'white' => $headers['White'] ?? 'White',
            'black' => $headers['Black'] ?? 'Black',
            'result' => $headers['Result'] ?? '*',
            'played_at' => $headers['Date'] ?? null,
            'opening_eco' => $openingInfo['eco'],
            'opening_name' => $openingInfo['name'],
        ]);

        return response()->json($game, 201);
    }

    public function show(Request $request, Game $game)
    {
        abort_if($game->user_id !== $request->user()->id, 403);
        $game->load(['analyses' => fn ($q) => $q->latest()]);
        return response()->json($game);
    }

    public function destroy(Request $request, Game $game)
    {
        abort_if($game->user_id !== $request->user()->id, 403);
        $game->delete();
        return response()->json(['message' => 'Đã xóa ván cờ']);
    }
}