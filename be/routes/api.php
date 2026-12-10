<?php

use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GameController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->post('/evaluate-fen', function (\Illuminate\Http\Request $request, \App\Services\GameAnalyzer $analyzer) {
    $data = $request->validate([
        'fen' => ['required', 'string', 'max:120', 'regex:/^[1-8pnbrqkPNBRQK\/]+ [wb] (-|[KQkq]+) (-|[a-h][36]) \d+ \d+\z/'],
    ]);
    return response()->json($analyzer->evaluateSingleFen($data['fen']));
});

Route::get('/external-games', function (\Illuminate\Http\Request $request, \App\Services\ExternalChessImporter $importer) {
    $data = $request->validate([
        'platform' => ['required', 'in:chesscom,lichess'],
        'username' => ['required', 'string', 'max:60'],
    ]);

    try {
        $games = $importer->fetchRecentGames($data['platform'], $data['username'], 15);
        return response()->json(['games' => $games]);
    } catch (\Throwable $e) {
        return response()->json(['message' => $e->getMessage()], 422);
    }
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    Route::get('/games', [GameController::class, 'index']);
    Route::post('/games', [GameController::class, 'store']);
    Route::get('/games/{game}', [GameController::class, 'show']);
    Route::delete('/games/{game}', [GameController::class, 'destroy']);

    Route::post('/games/{game}/analyses', [AnalysisController::class, 'store']);
    Route::get('/analyses/{analysis}', [AnalysisController::class, 'show']);
    Route::get('/analyses/{analysis}/events', [AnalysisController::class, 'events']);
});

Route::options('/{any}', function () {
    return response()->noContent(204);
})->where('any', '.*');