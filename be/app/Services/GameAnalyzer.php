<?php

namespace App\Services;

use App\Models\Analysis;
use App\Models\MoveEval;

class GameAnalyzer
{
    public function detectOpening(array $sanMoves, string $rawPgn = ''): array
    {
        $openings = config('eco_openings', []);

        // 1. Xây dựng bảng tra cứu theo FEN (để bắt được mọi trường hợp đảo thứ tự nước đi)
        static $fenMap = null;
        if ($fenMap === null) {
            $fenMap = [];
            foreach ($openings as $line => $info) {
                $tempBoard = new ChessBoard();
                $tokens = preg_split('/\s+/', trim(preg_replace('/\d+\.\s*/', '', $line)));
                $valid = true;
                foreach ($tokens as $tok) {
                    if ($tok === '') continue;
                    if ($tempBoard->move($tok) === null) {
                        $valid = false;
                        break;
                    }
                }
                if ($valid) {
                    $fenKey = implode(' ', array_slice(explode(' ', $tempBoard->fen()), 0, 4));
                    $fenMap[$fenKey] = $info;
                }
            }
        }

        // 2. Chạy các nước đi thực tế của ván đấu qua ChessBoard và đối chiếu FEN
        $matched = null;
        $bookPlies = 0;
        $board = new ChessBoard();
        $maxCheck = min(count($sanMoves), 24);

        for ($i = 0; $i < $maxCheck; $i++) {
            if ($board->move($sanMoves[$i]) === null) break;
            $ply = $i + 1;
            $fenKey = implode(' ', array_slice(explode(' ', $board->fen()), 0, 4));

            if (isset($fenMap[$fenKey])) {
                $matched = $fenMap[$fenKey];
                $bookPlies = $ply;
            }
        }

        // 3. Fallback đọc từ tag PGN ([Opening], [ECOUrl] của Chess.com, hoặc [ECO])
        if (!$matched) {
            preg_match('/\[ECO\s+"([^"]+)"\]/', $rawPgn, $ecoM);
            preg_match('/\[Opening\s+"([^"]+)"\]/', $rawPgn, $openM);
            preg_match('/\[ECOUrl\s+"https?:\/\/www\.chess\.com\/openings\/([^"]+)"\]/', $rawPgn, $urlM);

            $ecoCode = $ecoM[1] ?? null;
            $openingName = $openM[1] ?? null;

            if (!$openingName && !empty($urlM[1])) {
                $slug = preg_replace('/-\d+\..*$/', '', $urlM[1]);
                $openingName = ucwords(str_replace('-', ' ', $slug));
            }

            if (!$openingName && $ecoCode) {
                $openingName = $this->fallbackEcoCategory($ecoCode);
            }

            if ($openingName || $ecoCode) {
                $matched = [
                    'eco'  => $ecoCode,
                    'name' => $openingName,
                ];
                $bookPlies = min(count($sanMoves), 6);
            }
        }

        return [
            'eco'        => $matched['eco'] ?? null,
            'name'       => $matched['name'] ?? null,
            'book_plies' => $bookPlies,
        ];
    }
    private function fallbackEcoCategory(string $eco): string
    {
        return match (true) {
            str_starts_with($eco, 'B1') => 'Caro-Kann Defense',
            str_starts_with($eco, 'B2'), str_starts_with($eco, 'B3'), str_starts_with($eco, 'B4'),
            str_starts_with($eco, 'B5'), str_starts_with($eco, 'B6'), str_starts_with($eco, 'B7'),
            str_starts_with($eco, 'B8'), str_starts_with($eco, 'B9') => 'Sicilian Defense',
            str_starts_with($eco, 'C0'), str_starts_with($eco, 'C1') => 'French Defense',
            str_starts_with($eco, 'C5') => 'Italian Game',
            str_starts_with($eco, 'C6'), str_starts_with($eco, 'C7'), str_starts_with($eco, 'C8'), str_starts_with($eco, 'C9') => 'Ruy Lopez',
            str_starts_with($eco, 'D1') => 'Slav Defense',
            str_starts_with($eco, 'D3'), str_starts_with($eco, 'D4'), str_starts_with($eco, 'D5'), str_starts_with($eco, 'D6') => "Queen's Gambit Declined",
            str_starts_with($eco, 'E2'), str_starts_with($eco, 'E3'), str_starts_with($eco, 'E4'), str_starts_with($eco, 'E5') => 'Nimzo-Indian Defense',
            str_starts_with($eco, 'E6'), str_starts_with($eco, 'E7'), str_starts_with($eco, 'E8'), str_starts_with($eco, 'E9') => "King's Indian Defense",
            default => "Opening ({$eco})",
        };
    }
    public function analyze(Analysis $analysis): void
    {
        $game = $analysis->game()->firstOrFail();
        $sanMoves = PgnParser::extractMoves((string) $game->pgn);
        $openingInfo = $this->detectOpening($sanMoves, (string) $game->pgn);
        if ($openingInfo['name']) {
            $game->update([
                'opening_eco'  => $openingInfo['eco'],
                'opening_name' => $openingInfo['name'],
            ]);
        }
        $totalPlies = count($sanMoves);

        if ($totalPlies === 0) {
            throw new \RuntimeException('Ván cờ không có nước đi nào.');
        }

        $engine = new StockfishEngine();
        $engine->newGame();

        // Đánh giá thế cờ xuất phát (ply 0 - góc nhìn Trắng)
        $prevEval = $engine->evaluateMoves([], $analysis->node_limit);

        $board = new ChessBoard();
        $uciHistory = [];
        $whiteAccuracies = [];
        $blackAccuracies = [];

        foreach ($sanMoves as $index => $san) {
            $ply = $index + 1;
            $isWhiteTurn = ($board->turn() === 'w');
            $fenBefore = $board->fen();

            $move = $board->move($san);
            if ($move === null) {
                throw new \RuntimeException("Nước đi không hợp lệ ở nửa nước {$ply}: {$san}");
            }

            $uciMove = $move['from'] . $move['to'] . ($move['promotion'] ?? '');
            $uciHistory[] = $uciMove;

            $winBeforeWhite = $this->evalToWhiteWinPercent($prevEval['cp'], $prevEval['mate']);
            $winBeforeMover = $isWhiteTurn ? $winBeforeWhite : (100 - $winBeforeWhite);

            if ($move['isCheckmate']) {
                $currEval = ['cp' => null, 'mate' => 0, 'bestmove' => null, 'pv' => null];
                $winAfterWhite = $isWhiteTurn ? 100.0 : 0.0;
                $evalCpWhite = null;
                $mateInWhite = 0;
            } else {
                $rawEval = $engine->evaluateMoves($uciHistory, $analysis->node_limit);

                $sign = $isWhiteTurn ? -1 : 1;
                $evalCpWhite = $rawEval['cp'] !== null ? $rawEval['cp'] * $sign : null;
                $mateInWhite = $rawEval['mate'] !== null ? $rawEval['mate'] * $sign : null;

                $currEval = [
                    'cp' => $evalCpWhite,
                    'mate' => $mateInWhite,
                    'bestmove' => $rawEval['bestmove'],
                    'pv' => $rawEval['pv'],
                ];
                $winAfterWhite = $this->evalToWhiteWinPercent($evalCpWhite, $mateInWhite);
            }

            $winAfterMover = $isWhiteTurn ? $winAfterWhite : (100 - $winAfterWhite);
            $winDrop = max(0.0, $winBeforeMover - $winAfterMover);

            $bestMoveBefore = $prevEval['bestmove'];
            $winGain = $winAfterMover - $winBeforeMover;
            $label = null;
            if ($ply <= $openingInfo['book_plies']) {
                $label = 'book';
            } elseif ($winDrop >= 15) {
                $label = 'blunder';
            } elseif ($winDrop >= 10) {
                $label = 'mistake';
            } elseif ($winDrop >= 5) {
                $label = 'inaccuracy';
            } elseif ($uciMove !== $bestMoveBefore && $winGain >= 3.0 && $winAfterMover >= 55.0) {
                // Brilliant: nước đi xuất sắc ngoài dự đoán ban đầu của engine và tạo ưu thế lớn
                $label = 'brilliant';
            } elseif ($uciMove === $bestMoveBefore && $winBeforeMover >= 35.0 && $winBeforeMover <= 65.0 && $winAfterMover >= 55.0) {
                // Critical Move: nước đi duy nhất chính xác trong thế cờ căng thẳng giúp xoay chuyển cục diện
                $label = 'critical';
            } elseif ($uciMove === $bestMoveBefore || $winDrop <= 0.2) {
                $label = 'best';
            } else {
                $label = 'okay';
            }

            $accuracy = $winDrop <= 0
                ? 100.0
                : max(0.0, min(100.0, 103.1668 * exp(-0.04354 * $winDrop) - 3.1669));

            if ($isWhiteTurn) {
                $whiteAccuracies[] = $accuracy;
            } else {
                $blackAccuracies[] = $accuracy;
            }

            MoveEval::updateOrCreate(
                ['analysis_id' => $analysis->id, 'ply' => $ply],
                [
                    'san' => $move['san'],
                    'uci' => $uciMove,
                    'fen_before' => $fenBefore,
                    'eval_cp' => $evalCpWhite,
                    'mate_in' => $mateInWhite,
                    'best_move' => $bestMoveBefore,
                    'pv' => $prevEval['pv'],
                    'win_drop' => round($winDrop, 2),
                    'label' => $label,
                ]
            );

            $prevEval = $currEval;

            $progress = (int) round(($ply / $totalPlies) * 100);
            $analysis->update(['progress' => $progress]);
        }

        $engine->close();

        $analysis->update([
            'status' => 'done',
            'progress' => 100,
            'white_accuracy' => count($whiteAccuracies) ? round(array_sum($whiteAccuracies) / count($whiteAccuracies), 1) : 100,
            'black_accuracy' => count($blackAccuracies) ? round(array_sum($blackAccuracies) / count($blackAccuracies), 1) : 100,
            'finished_at' => now(),
        ]);
    }
    public function evaluateSingleFen(string $fen, int $nodeLimit = 100000): array
    {
        $engine = new StockfishEngine();
        $engine->newGame();

        $rawEval = $engine->evaluateFen($fen, $nodeLimit);
        $engine->close();

        // Quy đổi điểm về góc nhìn của Trắng (nếu đến lượt Đen thì đảo dấu)
        $turn = explode(' ', trim($fen))[1] ?? 'w';
        $sign = ($turn === 'b') ? -1 : 1;

        $evalCp = $rawEval['cp'] !== null ? $rawEval['cp'] * $sign : null;
        $mateIn = $rawEval['mate'] !== null ? $rawEval['mate'] * $sign : null;

        return [
            'eval_cp'   => $evalCp,
            'mate_in'   => $mateIn,
            'best_move' => $rawEval['bestmove'],
            'pv'        => $rawEval['pv'],
        ];
    }
    private function evalToWhiteWinPercent(?int $cp, ?int $mate): float
    {
        if ($mate !== null) {
            return $mate > 0 ? 100.0 : 0.0;
        }
        $cp = $cp ?? 0;
        return 50.0 + 50.0 * (2.0 / (1.0 + exp(-0.00368208 * $cp)) - 1.0);
    }
}