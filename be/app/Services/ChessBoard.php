<?php

namespace App\Services;

class ChessBoard
{
    private array $board = [];
    private string $turn = 'w';
    private array $castling = ['K' => true, 'Q' => true, 'k' => true, 'q' => true];
    private string $ep = '-';
    private int $halfmove = 0;
    private int $fullmove = 1;

    public function __construct()
    {
        $this->loadFen('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1');
    }

    public function turn(): string
    {
        return $this->turn;
    }

    public function fen(): string
    {
        $rows = [];
        for ($r = 0; $r < 8; $r++) {
            $empty = 0;
            $rowStr = '';
            for ($c = 0; $c < 8; $c++) {
                $p = $this->board[$r][$c];
                if ($p === '') {
                    $empty++;
                } else {
                    if ($empty > 0) {
                        $rowStr .= $empty;
                        $empty = 0;
                    }
                    $rowStr .= $p;
                }
            }
            if ($empty > 0) $rowStr .= $empty;
            $rows[] = $rowStr;
        }
        $castleStr = implode('', array_keys(array_filter($this->castling))) ?: '-';
        return implode('/', $rows) . " {$this->turn} {$castleStr} {$this->ep} {$this->halfmove} {$this->fullmove}";
    }

    public function loadFen(string $fen): void
    {
        [$pos, $turn, $castle, $ep, $half, $full] = explode(' ', $fen);
        $this->board = array_fill(0, 8, array_fill(0, 8, ''));
        foreach (explode('/', $pos) as $r => $row) {
            $c = 0;
            for ($i = 0; $i < strlen($row); $i++) {
                $ch = $row[$i];
                if (ctype_digit($ch)) {
                    $c += (int)$ch;
                } else {
                    $this->board[$r][$c++] = $ch;
                }
            }
        }
        $this->turn = $turn;
        $this->castling = [
            'K' => str_contains($castle, 'K'),
            'Q' => str_contains($castle, 'Q'),
            'k' => str_contains($castle, 'k'),
            'q' => str_contains($castle, 'q'),
        ];
        $this->ep = $ep;
        $this->halfmove = (int)$half;
        $this->fullmove = (int)$full;
    }

    /**
     * Thực hiện nước đi SAN (vd: "e4", "Nf3", "O-O", "exd5", "e8=Q+")
     * Trả về ['from' => 'e2', 'to' => 'e4', 'san' => 'e4', 'promotion' => null, 'isCheckmate' => bool]
     */
    public function move(string $san): ?array
    {
        $isCheckmate = str_contains($san, '#');
        $clean = rtrim($san, '+#!?');
        $isWhite = ($this->turn === 'w');

        // 1. Xử lý nhập thành O-O và O-O-O
        if ($clean === 'O-O' || $clean === '0-0') {
            $r = $isWhite ? 7 : 0;
            $this->board[$r][6] = $this->board[$r][4];
            $this->board[$r][4] = '';
            $this->board[$r][5] = $this->board[$r][7];
            $this->board[$r][7] = '';
            $this->updateCastlingAfterMove($r, 4);
            $this->ep = '-';
            $this->switchTurn();
            return ['from' => $isWhite ? 'e1' : 'e8', 'to' => $isWhite ? 'g1' : 'g8', 'san' => $san, 'promotion' => null, 'isCheckmate' => $isCheckmate];
        }
        if ($clean === 'O-O-O' || $clean === '0-0-0') {
            $r = $isWhite ? 7 : 0;
            $this->board[$r][2] = $this->board[$r][4];
            $this->board[$r][4] = '';
            $this->board[$r][3] = $this->board[$r][0];
            $this->board[$r][0] = '';
            $this->updateCastlingAfterMove($r, 4);
            $this->ep = '-';
            $this->switchTurn();
            return ['from' => $isWhite ? 'e1' : 'e8', 'to' => $isWhite ? 'c1' : 'c8', 'san' => $san, 'promotion' => null, 'isCheckmate' => $isCheckmate];
        }

        // 2. Parse SAN thông thường: ^([NBRQK])?([a-h])?([1-8])?x?([a-h][1-8])(=([NBRQ]))?$
        if (!preg_match('/^([NBRQK])?([a-h])?([1-8])?x?([a-h][1-8])(=([NBRQ]))?$/', $clean, $m)) {
            return null;
        }

        $pieceType = $m[1] !== '' ? $m[1] : 'P';
        $fromFileHint = $m[2] !== '' ? (ord($m[2]) - 97) : null;
        $fromRankHint = $m[3] !== '' ? (8 - (int)$m[3]) : null;
        $toSq = $m[4];
        $promo = isset($m[6]) && $m[6] !== '' ? strtolower($m[6]) : null;

        [$toR, $toC] = $this->sqToCoord($toSq);
        $targetPiece = $isWhite ? $pieceType : strtolower($pieceType);

        // Tìm quân phù hợp có thể đi tới ($toR, $toC)
        $candidates = [];
        for ($r = 0; $r < 8; $r++) {
            if ($fromRankHint !== null && $r !== $fromRankHint) continue;
            for ($c = 0; $c < 8; $c++) {
                if ($fromFileHint !== null && $c !== $fromFileHint) continue;
                if ($this->board[$r][$c] !== $targetPiece) continue;
                if ($this->canReach($pieceType, $r, $c, $toR, $toC, $isWhite)) {
                    $candidates[] = [$r, $c];
                }
            }
        }

        if (count($candidates) === 0) {
            return null;
        }

        // Nếu có nhiều hơn 1 quân cùng loại tới được (do ghim vua), loại bỏ nước làm vua mình bị chiếu
        [$fromR, $fromC] = $candidates[0];
        if (count($candidates) > 1) {
            foreach ($candidates as [$cr, $cc]) {
                if (!$this->leavesKingInCheck($cr, $cc, $toR, $toC, $isWhite)) {
                    [$fromR, $fromC] = [$cr, $cc];
                    break;
                }
            }
        }

        $fromSq = $this->coordToSq($fromR, $fromC);

        // Xử lý bắt tốt qua đường (En Passant)
        if ($pieceType === 'P' && $toSq === $this->ep && $this->board[$toR][$toC] === '') {
            $this->board[$fromR][$toC] = '';
        }

        // Cập nhật En Passant mới nếu tốt tiến 2 ô
        if ($pieceType === 'P' && abs($toR - $fromR) === 2) {
            $epR = ($fromR + $toR) / 2;
            $this->ep = $this->coordToSq($epR, $fromC);
        } else {
            $this->ep = '-';
        }

        // Di chuyển quân & phong cấp
        $this->board[$toR][$toC] = $promo
            ? ($isWhite ? strtoupper($promo) : strtolower($promo))
            : $this->board[$fromR][$fromC];
        $this->board[$fromR][$fromC] = '';

        $this->updateCastlingAfterMove($fromR, $fromC);
        $this->updateCastlingAfterMove($toR, $toC);
        $this->switchTurn();

        return [
            'from' => $fromSq,
            'to' => $toSq,
            'san' => $san,
            'promotion' => $promo,
            'isCheckmate' => $isCheckmate,
        ];
    }

    private function canReach(string $type, int $r1, int $c1, int $r2, int $c2, bool $isWhite): bool
    {
        if ($r1 === $r2 && $c1 === $c2) return false;
        $dest = $this->board[$r2][$c2];
        if ($dest !== '' && ($isWhite ? ctype_upper($dest) : ctype_lower($dest))) return false;

        $dr = $r2 - $r1;
        $dc = $c2 - $c1;

        switch ($type) {
            case 'P':
                $dir = $isWhite ? -1 : 1;
                $startRow = $isWhite ? 6 : 1;
                if ($dc === 0 && $dest === '') {
                    if ($dr === $dir) return true;
                    if ($r1 === $startRow && $dr === 2 * $dir && $this->board[$r1 + $dir][$c1] === '') return true;
                }
                if (abs($dc) === 1 && $dr === $dir) {
                    if ($dest !== '') return true;
                    if ($this->coordToSq($r2, $c2) === $this->ep) return true;
                }
                return false;
            case 'N':
                return (abs($dr) === 2 && abs($dc) === 1) || (abs($dr) === 1 && abs($dc) === 2);
            case 'K':
                return abs($dr) <= 1 && abs($dc) <= 1;
            case 'R':
                return ($dr === 0 || $dc === 0) && $this->isPathClear($r1, $c1, $r2, $c2);
            case 'B':
                return abs($dr) === abs($dc) && $this->isPathClear($r1, $c1, $r2, $c2);
            case 'Q':
                return ($dr === 0 || $dc === 0 || abs($dr) === abs($dc)) && $this->isPathClear($r1, $c1, $r2, $c2);
        }
        return false;
    }

    private function isPathClear(int $r1, int $c1, int $r2, int $c2): bool
    {
        $stepR = $r2 <=> $r1;
        $stepC = $c2 <=> $c1;
        $r = $r1 + $stepR;
        $c = $c1 + $stepC;
        while ($r !== $r2 || $c !== $c2) {
            if ($this->board[$r][$c] !== '') return false;
            $r += $stepR;
            $c += $stepC;
        }
        return true;
    }
    public function isInCheck(): bool
    {
        $isWhite = ($this->turn === 'w');
        $kingChar = $isWhite ? 'K' : 'k';
        $kr = -1;
        $kc = -1;

        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                if ($this->board[$r][$c] === $kingChar) {
                    $kr = $r;
                    $kc = $c;
                    break 2;
                }
            }
        }

        if ($kr === -1) {
            return false;
        }

        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $p = $this->board[$r][$c];
                if ($p === '') continue;
                if ($isWhite ? ctype_lower($p) : ctype_upper($p)) {
                    if ($this->canReach(strtoupper($p), $r, $c, $kr, $kc, !$isWhite)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function countLegalMoves(): int
    {
        $isWhite = ($this->turn === 'w');
        $count = 0;

        for ($r1 = 0; $r1 < 8; $r1++) {
            for ($c1 = 0; $c1 < 8; $c1++) {
                $p = $this->board[$r1][$c1];
                if ($p === '') continue;
                if (ctype_upper($p) !== $isWhite) continue;

                $type = strtoupper($p);
                for ($r2 = 0; $r2 < 8; $r2++) {
                    for ($c2 = 0; $c2 < 8; $c2++) {
                        if (!$this->canReach($type, $r1, $c1, $r2, $c2, $isWhite)) {
                            continue;
                        }
                        if ($this->leavesKingInCheck($r1, $c1, $r2, $c2, $isWhite)) {
                            continue;
                        }
                        if ($type === 'P' && ($r2 === 0 || $r2 === 7)) {
                            $count += 4;
                        } else {
                            $count++;
                        }
                    }
                }
            }
        }

        return $count;
    }            
    private function leavesKingInCheck(int $r1, int $c1, int $r2, int $c2, bool $isWhite): bool
    {
        $backup = $this->board;
        $this->board[$r2][$c2] = $this->board[$r1][$c1];
        $this->board[$r1][$c1] = '';

        $kingChar = $isWhite ? 'K' : 'k';
        $kr = -1;
        $kc = -1;
        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                if ($this->board[$r][$c] === $kingChar) {
                    $kr = $r;
                    $kc = $c;
                }
            }
        }

        $inCheck = false;
        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $p = $this->board[$r][$c];
                if ($p === '') continue;
                if ($isWhite ? ctype_lower($p) : ctype_upper($p)) {
                    if ($this->canReach(strtoupper($p), $r, $c, $kr, $kc, !$isWhite)) {
                        $inCheck = true;
                        break 2;
                    }
                }
            }
        }

        $this->board = $backup;
        return $inCheck;
    }

    private function updateCastlingAfterMove(int $r, int $c): void
    {
        if ($r === 7 && $c === 4) { $this->castling['K'] = false; $this->castling['Q'] = false; }
        if ($r === 7 && $c === 7) $this->castling['K'] = false;
        if ($r === 7 && $c === 0) $this->castling['Q'] = false;
        if ($r === 0 && $c === 4) { $this->castling['k'] = false; $this->castling['q'] = false; }
        if ($r === 0 && $c === 7) $this->castling['k'] = false;
        if ($r === 0 && $c === 0) $this->castling['q'] = false;
    }

    private function switchTurn(): void
    {
        if ($this->turn === 'b') $this->fullmove++;
        $this->turn = ($this->turn === 'w') ? 'b' : 'w';
    }

    private function sqToCoord(string $sq): array
    {
        return [8 - (int)$sq[1], ord($sq[0]) - 97];
    }

    private function coordToSq(int $r, int $c): string
    {
        return chr(97 + $c) . (8 - $r);
    }
    public function canOpponentCaptureSquare(string $toSq): bool
    {
        [$toR, $toC] = $this->sqToCoord($toSq);
        $targetPiece = $this->board[$toR][$toC];
        if ($targetPiece === '') {
            return false;
        }

        $isWhite = ($this->turn === 'w');

        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $p = $this->board[$r][$c];
                if ($p === '') continue;

                $isPieceWhite = ctype_upper($p);
                if ($isPieceWhite !== $isWhite) continue;

                $pieceType = strtoupper($p);
                if ($this->canReach($pieceType, $r, $c, $toR, $toC, $isWhite)) {
                    if (!$this->leavesKingInCheck($r, $c, $toR, $toC, $isWhite)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

}