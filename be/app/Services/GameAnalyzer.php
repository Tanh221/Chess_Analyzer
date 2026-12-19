<?php

namespace App\Services;

use App\Models\Analysis;
use App\Models\MoveEval;

class GameAnalyzer
{
    private const PIECE_VALUES = [
        'p' => 100,
        'n' => 320,
        'b' => 330,
        'r' => 500,
        'q' => 900,
        'k' => 20000,
    ];

    public function detectOpening(array $sanMoves, string $rawPgn = ''): array
    {
        $openings = config('eco_openings', []);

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

        $matched = null;
        $bookPlies = 0;
        $board = new ChessBoard();
        $maxCheck = min(count($sanMoves), 30);

        for ($i = 0; $i < $maxCheck; $i++) {
            if ($board->move($sanMoves[$i]) === null) break;
            $ply = $i + 1;
            $fenKey = implode(' ', array_slice(explode(' ', $board->fen()), 0, 4));

            if (isset($fenMap[$fenKey])) {
                $matched = $fenMap[$fenKey];
                $bookPlies = $ply;
            }
        }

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

        $prevEval = $engine->evaluateMoves([], $analysis->node_limit);

        $board = new ChessBoard();
        $uciHistory = [];
        $winPercentsAfter = [];
        $moveRecords = [];
        $multiPvRestored = true;

        foreach ($sanMoves as $index => $san) {
            $ply = $index + 1;
            $isWhiteTurn = ($board->turn() === 'w');
            $oppColor = $isWhiteTurn ? 'b' : 'w';
            $fenBefore = $board->fen();
            $legalMoveCount = $board->countLegalMoves();
            $isForcedMove = ($legalMoveCount <= 1);
            $wasInCheck = $board->isInCheck();

            $destSq = $this->extractDestSquare($san);
            $capturedValue = $this->getPieceValueAtSquare($fenBefore, $destSq, $oppColor, $san);
            $moverPieceValue = $this->getMoverPieceValue($fenBefore, $san, $isWhiteTurn);
            $isRecapture = str_contains($san, 'x')
                && $capturedValue > 0
                && $this->isRecaptureOnSquare($fenBefore, $destSq, $isWhiteTurn);

            $move = $board->move($san);
            if ($move === null) {
                throw new \RuntimeException("Nước đi không hợp lệ ở nửa nước {$ply}: {$san}");
            }

            $fenAfter = $board->fen();
            $uciMove = $move['from'] . $move['to'] . ($move['promotion'] ?? '');
            $uciHistory[] = $uciMove;

            $winBeforeWhite = $this->evalToWhiteWinPercent($prevEval['cp'], $prevEval['mate']);
            $winBeforeMover = $isWhiteTurn ? $winBeforeWhite : (100.0 - $winBeforeWhite);

            if ($move['isCheckmate']) {
                $mateVal = $isWhiteTurn ? 0 : -1;
                $currEval = ['cp' => null, 'mate' => $mateVal, 'bestmove' => null, 'pv' => null];
                $winAfterWhite = $isWhiteTurn ? 100.0 : 0.0;
                $evalCpWhite = null;
                $mateInWhite = $mateVal;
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

            $winAfterMover = $isWhiteTurn ? $winAfterWhite : (100.0 - $winAfterWhite);
            $winDrop = max(0.0, $winBeforeMover - $winAfterMover);
            $winPercentsAfter[] = $winAfterWhite;

            $bestMoveBefore = $prevEval['bestmove'];
            $oppSeeGain = (!$move['isCheckmate'] && !empty($move['to']))
                ? $this->opponentSeeGain($fenAfter, $move['to'], $oppColor)
                : 0;
            $opponentCanCaptureDest = (!$move['isCheckmate'] && !empty($move['to']))
                ? $board->canOpponentCaptureSquare($move['to'])
                : false;

            $netSacrifice = $oppSeeGain - $capturedValue;
            $isBookMove = ($ply <= min(30, $openingInfo['book_plies'])) && ($winDrop < 10.0);

            $secondBestLoss = $this->estimateSecondBestLoss(
                $prevEval,
                $winBeforeMover,
                $winAfterMover,
                $uciMove,
                $bestMoveBefore
            );
            $isRetreatMove = $this->isRetreatMove($move['from'], $move['to'], $isWhiteTurn, $san);

            // Chỉ gọi MultiPV=4 cho các nước ứng viên tricky để tránh làm chậm toàn bộ ván
            $goodOppReplies = 0;
            $canCheckTricky = !$isBookMove
                && !$isForcedMove
                && !$move['isCheckmate']
                && !$isRetreatMove
                && !$isRecapture
                && $winDrop >= 1.5
                && $winDrop < 12.0
                && $winAfterMover >= 35.0
                && $winBeforeMover >= 30.0;

            if ($canCheckTricky && method_exists($engine, 'evaluateMovesMultiPv')) {
                $oppPvLines = $engine->evaluateMovesMultiPv($uciHistory, $analysis->node_limit, 4);
                $goodOppReplies = $this->countGoodOpponentReplies($oppPvLines);
                $multiPvRestored = false;
            }

            $label = $this->classifyMove(
                isBookMove: $isBookMove,
                isForcedMove: $isForcedMove,
                wasInCheck: $wasInCheck,
                isRetreatMove: $isRetreatMove,
                goodOppReplies: $goodOppReplies,
                san: $san,
                uciMove: $uciMove,
                bestMoveBefore: $bestMoveBefore,
                winBeforeMover: $winBeforeMover,
                winAfterMover: $winAfterMover,
                winDrop: $winDrop,
                secondBestLoss: $secondBestLoss,
                oppSeeGain: $oppSeeGain,
                opponentCanCaptureDest: $opponentCanCaptureDest,
                capturedValue: $capturedValue,
                moverPieceValue: $moverPieceValue,
                netSacrifice: $netSacrifice,
                isRecapture: $isRecapture,
                isCheckmate: (bool) $move['isCheckmate']
            );

            $moveAccuracy = $this->computeMoveAccuracy($winDrop);
            $excludeFromAccuracy = $isBookMove || $isForcedMove;

            $moveRecords[] = [
                'ply' => $ply,
                'is_white' => $isWhiteTurn,
                'san' => $move['san'],
                'uci' => $uciMove,
                'fen_before' => $fenBefore,
                'eval_cp' => $evalCpWhite,
                'mate_in' => $mateInWhite,
                'best_move' => $bestMoveBefore,
                'pv' => $prevEval['pv'],
                'win_drop' => round($winDrop, 2),
                'label' => $label,
                'accuracy' => $moveAccuracy,
                'exclude_from_accuracy' => $excludeFromAccuracy,
            ];

            $prevEval = $currEval;

            $progress = (int) round((($ply / max(1, $totalPlies)) * 85));
            $analysis->update(['progress' => $progress]);
        }

        if (!$multiPvRestored && method_exists($engine, 'setMultiPv')) {
            $engine->setMultiPv(1);
        }
        $engine->close();

        $whiteAcc = $this->calculateSideAccuracy($moveRecords, $winPercentsAfter, true);
        $blackAcc = $this->calculateSideAccuracy($moveRecords, $winPercentsAfter, false);

        foreach ($moveRecords as $rec) {
            MoveEval::updateOrCreate(
                ['analysis_id' => $analysis->id, 'ply' => $rec['ply']],
                [
                    'san' => $rec['san'],
                    'uci' => $rec['uci'],
                    'fen_before' => $rec['fen_before'],
                    'eval_cp' => $rec['eval_cp'],
                    'mate_in' => $rec['mate_in'],
                    'best_move' => $rec['best_move'],
                    'pv' => $rec['pv'],
                    'win_drop' => $rec['win_drop'],
                    'label' => $rec['label'],
                ]
            );
        }

        $analysis->update([
            'status' => 'done',
            'progress' => 100,
            'white_accuracy' => $whiteAcc,
            'black_accuracy' => $blackAcc,
            'finished_at' => now(),
        ]);
    }

    private function classifyMove(
        bool $isBookMove,
        bool $isForcedMove,
        bool $wasInCheck,
        bool $isRetreatMove,
        int $goodOppReplies,
        string $san,
        string $uciMove,
        ?string $bestMoveBefore,
        float $winBeforeMover,
        float $winAfterMover,
        float $winDrop,
        float $secondBestLoss,
        int $oppSeeGain,
        bool $opponentCanCaptureDest,
        int $capturedValue,
        int $moverPieceValue,
        int $netSacrifice,
        bool $isRecapture,
        bool $isCheckmate
    ): string {
        // 6. Book
        if ($isBookMove) {
            return 'book';
        }

        // 7. Forced
        if ($isForcedMove) {
            return 'forced';
        }

        // 1. Brilliant
        $isDecided = $winBeforeMover >= 97.0 || $winBeforeMover <= 3.0;
        $isTopOrHalfPawn = ($uciMove === $bestMoveBefore) || ($winDrop <= 4.0);
        $isEvenExchange = str_contains($san, 'x')
            && ($capturedValue + 60 >= $moverPieceValue)
            && ($netSacrifice < 180);
        $hasMaterialSacrifice = $opponentCanCaptureDest
            && !$isCheckmate
            && !$isDecided
            && !$isEvenExchange
            && $oppSeeGain >= 200
            && ($netSacrifice >= 180 || $capturedValue < $moverPieceValue)
            && $winAfterMover >= 35.0
            && $isTopOrHalfPawn;

        if ($hasMaterialSacrifice) {
            return 'brilliant';
        }

        // 2. Critical
        if (
            $uciMove === $bestMoveBefore
            && $winBeforeMover >= 35.0
            && $winBeforeMover <= 65.0
            && $winAfterMover >= 55.0
        ) {
            return 'critical';
        }

        // 3. Best
        if ($uciMove === $bestMoveBefore || $winDrop <= 0.5) {
            return 'best';
        }

        // 11. Missed win
        if ($winBeforeMover >= 85.0 && $winAfterMover < 60.0 && $winAfterMover >= 30.0) {
            return 'missed_win';
        }

        // 10. Blunder
        $convertedWinningToLost = ($winBeforeMover >= 65.0 && $winAfterMover <= 35.0);
        if ($winDrop >= 20.0 || $convertedWinningToLost) {
            return 'blunder';
        }

        // Tricky: không phải best move, nằm trong nhóm good/okay/inaccuracy,
        // tạo đe dọa và ép đối thủ chỉ còn 1-2 nước giữ được lợi thế/thế trận
        if ($this->isTrickyMove(
            isRetreatMove: $isRetreatMove,
            isRecapture: $isRecapture,
            goodOppReplies: $goodOppReplies,
            san: $san,
            winBeforeMover: $winBeforeMover,
            winAfterMover: $winAfterMover,
            winDrop: $winDrop,
            opponentCanCaptureDest: $opponentCanCaptureDest,
            oppSeeGain: $oppSeeGain
        )) {
            return 'tricky';
        }

        // 9. Mistake
        if ($winDrop >= 10.0) {
            return 'mistake';
        }

        // 8. Inaccuracy
        if ($winDrop >= 5.0) {
            return 'inaccuracy';
        }

        // 4. Okay
        if ($winDrop >= 2.0) {
            return 'okay';
        }

        // 5. Good
        return 'good';
    }

    private function isTrickyMove(
        bool $isRetreatMove,
        bool $isRecapture,
        int $goodOppReplies,
        string $san,
        float $winBeforeMover,
        float $winAfterMover,
        float $winDrop,
        bool $opponentCanCaptureDest,
        int $oppSeeGain
    ): bool {
        if ($isRetreatMove || $isRecapture) {
            return false;
        }

        if ($winDrop < 1.5 || $winDrop >= 12.0) {
            return false;
        }

        if ($winAfterMover < 35.0 || $winBeforeMover < 30.0) {
            return false;
        }

        $createsThreat = str_contains($san, '+')
            || str_contains($san, 'x')
            || ($opponentCanCaptureDest && $oppSeeGain >= 100);

        $narrowAdvantageReplies = ($goodOppReplies === 1 || $goodOppReplies === 2);

        return $createsThreat && $narrowAdvantageReplies;
    }

    private function countGoodOpponentReplies(array $pvLines, float $toleranceWin = 5.0): int
    {
        if (empty($pvLines)) {
            return 0;
        }

        $oppWins = [];
        foreach ($pvLines as $line) {
            $cp = $line['cp'] ?? null;
            $mate = $line['mate'] ?? null;
            if ($cp === null && $mate === null) {
                continue;
            }
            // Điểm MultiPV từ Stockfish tính theo lượt hiện tại (chính là lượt của đối thủ)
            $oppWins[] = $this->evalToWhiteWinPercent($cp, $mate);
        }

        if (empty($oppWins)) {
            return 0;
        }

        $bestOppWin = max($oppWins);
        $count = 0;
        foreach ($oppWins as $w) {
            if ($w >= $bestOppWin - $toleranceWin) {
                $count++;
            }
        }

        return $count;
    }

    private function isRetreatMove(string $from, string $to, bool $isWhiteTurn, string $san): bool
    {
        if (str_contains($san, '+') || str_contains($san, '#')) {
            return false;
        }
        $fromCoord = $this->squareToCoord($from);
        $toCoord = $this->squareToCoord($to);
        if (!$fromCoord || !$toCoord) {
            return false;
        }
        [$fromRow] = $fromCoord;
        [$toRow] = $toCoord;

        return $isWhiteTurn ? ($toRow > $fromRow) : ($toRow < $fromRow);
    }

    private function estimateSecondBestLoss(
        array $prevEval,
        float $winBeforeMover,
        float $winAfterMover,
        string $uciMove,
        ?string $bestMoveBefore
    ): float {
        if (isset($prevEval['second_cp']) && $prevEval['second_cp'] !== null) {
            $secondWin = $this->evalToWhiteWinPercent($prevEval['second_cp'], $prevEval['second_mate'] ?? null);
            return max(0.0, $winBeforeMover - $secondWin);
        }
        return ($uciMove === $bestMoveBefore) ? 0.0 : max(0.0, $winBeforeMover - $winAfterMover);
    }

    private function isRecaptureOnSquare(string $fenBefore, ?string $destSq, bool $isWhiteTurn): bool
    {
        if (!$destSq) {
            return false;
        }
        $grid = $this->fenToGrid($fenBefore);
        $coord = $this->squareToCoord($destSq);
        if (!$coord) {
            return false;
        }
        [$tr, $tc] = $coord;
        $occupant = $grid[$tr][$tc] ?? null;
        if ($occupant === null) {
            return false;
        }
        $occupantIsWhite = ctype_upper($occupant);
        return $occupantIsWhite !== $isWhiteTurn;
    }

    private function computeMoveAccuracy(float $winDrop): float
    {
        if ($winDrop <= 0.0) {
            return 100.0;
        }
        $raw = 103.1668 * exp(-0.04354 * $winDrop) - 3.1669;
        return max(0.0, min(100.0, $raw));
    }

    private function calculateSideAccuracy(array $moveRecords, array $winPercentsAfter, bool $forWhite): float
    {
        $weightedNum = 0.0;
        $weightedDen = 0.0;
        $harmonicTerms = [];

        foreach ($moveRecords as $idx => $rec) {
            if ($rec['is_white'] !== $forWhite || $rec['exclude_from_accuracy']) {
                continue;
            }

            $acc = max(0.01, (float) $rec['accuracy']);
            $weight = $this->computeWindowWeight($winPercentsAfter, $idx, $forWhite);

            $weightedNum += $acc * $weight;
            $weightedDen += $weight;
            $harmonicTerms[] = 1.0 / $acc;
        }

        if (count($harmonicTerms) === 0 || $weightedDen <= 0.0) {
            return 100.0;
        }

        $weightedMean = $weightedNum / $weightedDen;
        $harmonicMean = count($harmonicTerms) / array_sum($harmonicTerms);

        return round(($weightedMean + $harmonicMean) / 2.0, 1);
    }

    private function computeWindowWeight(array $winPercentsAfter, int $centerIdx, bool $forWhite): float
    {
        $halfWindow = 4;
        $start = max(0, $centerIdx - $halfWindow);
        $end = min(count($winPercentsAfter) - 1, $centerIdx + $halfWindow);

        $values = [];
        for ($i = $start; $i <= $end; $i++) {
            $w = $winPercentsAfter[$i];
            $values[] = $forWhite ? $w : (100.0 - $w);
        }

        $n = count($values);
        if ($n <= 1) {
            return 1.0;
        }

        $mean = array_sum($values) / $n;
        $variance = 0.0;
        foreach ($values as $v) {
            $diff = $v - $mean;
            $variance += $diff * $diff;
        }
        $stdDev = sqrt($variance / $n);

        return max(0.5, min(12.0, $stdDev));
    }

    private function getMoverPieceValue(string $fen, string $san, bool $isWhiteTurn): int
    {
        $clean = rtrim($san, '+#!?');
        if ($clean === 'O-O' || $clean === 'O-O-O' || $clean === '0-0' || $clean === '0-0-0') {
            return self::PIECE_VALUES['k'];
        }
        if (preg_match('/^([NBRQK])/', $clean, $m)) {
            return self::PIECE_VALUES[strtolower($m[1])] ?? self::PIECE_VALUES['p'];
        }
        if (preg_match('/=([QRBN])$/i', $clean, $pm)) {
            return self::PIECE_VALUES[strtolower($pm[1])] ?? self::PIECE_VALUES['p'];
        }
        return self::PIECE_VALUES['p'];
    }

    private function extractDestSquare(string $san): ?string
    {
        $clean = preg_replace('/[+#?!]+$/', '', trim($san));
        $clean = preg_replace('/=[QRBN]$/i', '', $clean);
        if (preg_match('/([a-h][1-8])$/', $clean, $m)) {
            return strtolower($m[1]);
        }
        return null;
    }

    private function getPieceValueAtSquare(string $fen, ?string $square, string $oppColor, string $san): int
    {
        if (!str_contains($san, 'x') || $square === null) {
            return 0;
        }

        $grid = $this->fenToGrid($fen);
        $coord = $this->squareToCoord($square);
        if ($coord === null) {
            return 0;
        }

        [$r, $c] = $coord;
        $piece = $grid[$r][$c] ?? null;

        if ($piece === null) {
            return self::PIECE_VALUES['p'];
        }

        $color = ctype_upper($piece) ? 'w' : 'b';
        if ($color !== $oppColor) {
            return 0;
        }

        return self::PIECE_VALUES[strtolower($piece)] ?? 0;
    }

    private function opponentSeeGain(string $fen, string $targetSquare, string $oppColor): int
    {
        $grid = $this->fenToGrid($fen);
        $targetCoord = $this->squareToCoord($targetSquare);
        if ($targetCoord === null) {
            return 0;
        }

        [$tr, $tc] = $targetCoord;
        $occupant = $grid[$tr][$tc] ?? null;
        if ($occupant === null) {
            return 0;
        }

        $occupantVal = self::PIECE_VALUES[strtolower($occupant)] ?? 0;
        $moverColor = ($oppColor === 'w') ? 'b' : 'w';

        $gain = $this->seeMinimax($grid, $tr, $tc, $oppColor, $oppColor, $moverColor, $occupantVal, 0);
        return max(0, $gain);
    }

    private function seeMinimax(
        array &$grid,
        int $tr,
        int $tc,
        string $currentTurn,
        string $maximizerSide,
        string $minimizerSide,
        int $capturedPieceVal,
        int $depth
    ): int {
        if ($depth >= 16) {
            return 0;
        }

        $attacker = $this->findLeastValuableAttacker($grid, $tr, $tc, $currentTurn);
        if ($attacker === null) {
            return 0;
        }

        [$ar, $ac, $pieceChar, $attackerVal] = $attacker;
        $nextTurn = ($currentTurn === 'w') ? 'b' : 'w';

        $prevTarget = $grid[$tr][$tc];
        $grid[$ar][$ac] = null;
        $grid[$tr][$tc] = $pieceChar;

        $futureDelta = $this->seeMinimax(
            $grid,
            $tr,
            $tc,
            $nextTurn,
            $maximizerSide,
            $minimizerSide,
            $attackerVal,
            $depth + 1
        );

        $grid[$ar][$ac] = $pieceChar;
        $grid[$tr][$tc] = $prevTarget;

        if ($currentTurn === $maximizerSide) {
            return max(0, $capturedPieceVal + $futureDelta);
        }

        return min(0, -$capturedPieceVal + $futureDelta);
    }

    private function findLeastValuableAttacker(array $grid, int $tr, int $tc, string $side): ?array
    {
        $best = null;

        $consider = function (int $r, int $c) use (&$grid, $side, &$best): void {
            if ($r < 0 || $r > 7 || $c < 0 || $c > 7) {
                return;
            }
            $p = $grid[$r][$c];
            if ($p === null) {
                return;
            }
            $pColor = ctype_upper($p) ? 'w' : 'b';
            if ($pColor !== $side) {
                return;
            }
            $type = strtolower($p);
            $val = self::PIECE_VALUES[$type] ?? 999999;
            if ($best === null || $val < $best[3]) {
                $best = [$r, $c, $p, $val];
            }
        };

        $pawnRow = ($side === 'w') ? ($tr + 1) : ($tr - 1);
        if ($pawnRow >= 0 && $pawnRow <= 7) {
            foreach ([$tc - 1, $tc + 1] as $pc) {
                if ($pc >= 0 && $pc <= 7) {
                    $p = $grid[$pawnRow][$pc];
                    if ($p !== null && strtolower($p) === 'p' && ((ctype_upper($p) ? 'w' : 'b') === $side)) {
                        $consider($pawnRow, $pc);
                    }
                }
            }
        }

        $knightOffsets = [
            [-2, -1], [-2, 1], [-1, -2], [-1, 2],
            [1, -2],  [1, 2],  [2, -1],  [2, 1],
        ];
        foreach ($knightOffsets as [$dr, $dc]) {
            $nr = $tr + $dr;
            $nc = $tc + $dc;
            if ($nr >= 0 && $nr <= 7 && $nc >= 0 && $nc <= 7) {
                $p = $grid[$nr][$nc];
                if ($p !== null && strtolower($p) === 'n' && ((ctype_upper($p) ? 'w' : 'b') === $side)) {
                    $consider($nr, $nc);
                }
            }
        }

        $orthoDirs = [[-1, 0], [1, 0], [0, -1], [0, 1]];
        foreach ($orthoDirs as [$dr, $dc]) {
            $nr = $tr + $dr;
            $nc = $tc + $dc;
            while ($nr >= 0 && $nr <= 7 && $nc >= 0 && $nc <= 7) {
                $p = $grid[$nr][$nc];
                if ($p !== null) {
                    $type = strtolower($p);
                    if (((ctype_upper($p) ? 'w' : 'b') === $side) && in_array($type, ['r', 'q'], true)) {
                        $consider($nr, $nc);
                    }
                    break;
                }
                $nr += $dr;
                $nc += $dc;
            }
        }

        $diagDirs = [[-1, -1], [-1, 1], [1, -1], [1, 1]];
        foreach ($diagDirs as [$dr, $dc]) {
            $nr = $tr + $dr;
            $nc = $tc + $dc;
            while ($nr >= 0 && $nr <= 7 && $nc >= 0 && $nc <= 7) {
                $p = $grid[$nr][$nc];
                if ($p !== null) {
                    $type = strtolower($p);
                    if (((ctype_upper($p) ? 'w' : 'b') === $side) && in_array($type, ['b', 'q'], true)) {
                        $consider($nr, $nc);
                    }
                    break;
                }
                $nr += $dr;
                $nc += $dc;
            }
        }

        for ($dr = -1; $dr <= 1; $dr++) {
            for ($dc = -1; $dc <= 1; $dc++) {
                if ($dr === 0 && $dc === 0) continue;
                $nr = $tr + $dr;
                $nc = $tc + $dc;
                if ($nr >= 0 && $nr <= 7 && $nc >= 0 && $nc <= 7) {
                    $p = $grid[$nr][$nc];
                    if ($p !== null && strtolower($p) === 'k' && ((ctype_upper($p) ? 'w' : 'b') === $side)) {
                        $consider($nr, $nc);
                    }
                }
            }
        }

        return $best;
    }

    private function fenToGrid(string $fen): array
    {
        $placement = explode(' ', trim($fen))[0] ?? '';
        $rows = explode('/', $placement);
        $grid = array_fill(0, 8, array_fill(0, 8, null));

        for ($r = 0; $r < 8; $r++) {
            $rowStr = $rows[$r] ?? '';
            $c = 0;
            for ($i = 0; $i < strlen($rowStr) && $c < 8; $i++) {
                $ch = $rowStr[$i];
                if (ctype_digit($ch)) {
                    $c += (int) $ch;
                } else {
                    $grid[$r][$c] = $ch;
                    $c++;
                }
            }
        }

        return $grid;
    }

    private function squareToCoord(string $sq): ?array
    {
        if (strlen($sq) !== 2) {
            return null;
        }
        $file = ord(strtolower($sq[0])) - 97;
        $rank = (int) $sq[1];
        if ($file < 0 || $file > 7 || $rank < 1 || $rank > 8) {
            return null;
        }
        $row = 8 - $rank;
        return [$row, $file];
    }

    public function evaluateSingleFen(string $fen, int $nodeLimit = 50000): array
    {
        $engine = new StockfishEngine();
        $engine->newGame();

        $rawEval = $engine->evaluateFen($fen, $nodeLimit);
        $engine->close();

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