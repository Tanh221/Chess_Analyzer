<?php

namespace App\Services;

use RuntimeException;

class StockfishEngine
{
    private $process;
    private array $pipes = [];

    public function __construct()
    {
        $ext = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $localFallback = base_path("bin/stockfish{$ext}");

        $candidates = array_filter([
            env('STOCKFISH_PATH'),
            PHP_OS_FAMILY !== 'Windows' ? '/usr/games/stockfish' : null,
            $localFallback,
        ]);

        $binaryPath = null;
        foreach ($candidates as $path) {
            if (is_string($path) && $path !== '' && file_exists($path)) {
                $binaryPath = $path;
                break;
            }
        }

        if (!$binaryPath) {
            throw new RuntimeException("Không tìm thấy Stockfish binary. Đã kiểm tra: " . implode(', ', $candidates));
        }

        $descriptors = [
            0 => ['pipe', 'r'], // stdin
            1 => ['pipe', 'w'], // stdout
            2 => ['pipe', 'w'], // stderr
        ];

        $this->process = proc_open($binaryPath, $descriptors, $this->pipes);
        if (!is_resource($this->process)) {
            throw new RuntimeException('Không thể khởi chạy tiến trình Stockfish.');
        }

        $this->init();
    }

    private function send(string $command): void
    {
        fwrite($this->pipes[0], $command . "\n");
        fflush($this->pipes[0]);
    }

    private function waitFor(string $token): array
    {
        $lines = [];
        while (($line = fgets($this->pipes[1])) !== false) {
            $line = trim($line);
            $lines[] = $line;
            if (str_starts_with($line, $token)) {
                break;
            }
        }
        return $lines;
    }

    private function init(): void
    {
        $this->send('uci');
        $this->waitFor('uciok');
        $this->send('setoption name Threads value 1');
        $this->send('isready');
        $this->waitFor('readyok');
    }

    public function newGame(): void
    {
        $this->send('ucinewgame');
        $this->send('isready');
        $this->waitFor('readyok');
    }

    /**
     * Phân tích thế cờ dựa trên chuỗi nước đi UCI từ đầu ván
     * Trả về: ['cp' => ?int, 'mate' => ?int, 'bestmove' => ?string, 'pv' => ?string]
     */
    public function evaluateMoves(array $uciMoves, int $nodes = 50000): array
    {
        $movesStr = empty($uciMoves) ? '' : ' moves ' . implode(' ', $uciMoves);
        $this->send("position startpos{$movesStr}");
        $this->send("go nodes {$nodes}");

        $lines = $this->waitFor('bestmove');

        $cp = null;
        $mate = null;
        $pv = null;
        $bestMove = null;

        foreach ($lines as $line) {
            if (str_starts_with($line, 'info ') && !str_contains($line, 'lowerbound') && !str_contains($line, 'upperbound')) {
                if (preg_match('/score cp (-?\d+)/', $line, $m)) {
                    $cp = (int) $m[1];
                    $mate = null;
                } elseif (preg_match('/score mate (-?\d+)/', $line, $m)) {
                    $mate = (int) $m[1];
                    $cp = null;
                }

                if (preg_match('/ pv (.+)$/', $line, $m)) {
                    $pv = trim($m[1]);
                }
            }

            if (str_starts_with($line, 'bestmove ')) {
                $parts = explode(' ', $line);
                $bestMove = $parts[1] ?? null;
            }
        }

        return [
            'cp' => $cp,
            'mate' => $mate,
            'bestmove' => $bestMove,
            'pv' => $pv,
        ];
    }
    public function evaluateFen(string $fen, int $nodes = 100000): array
    {
        $this->send("position fen {$fen}");
        $this->send("go nodes {$nodes}");

        $lines = $this->waitFor('bestmove');

        $cp = null;
        $mate = null;
        $pv = null;
        $bestMove = null;

        foreach ($lines as $line) {
            if (str_starts_with($line, 'info ') && !str_contains($line, 'lowerbound') && !str_contains($line, 'upperbound')) {
                if (preg_match('/score cp (-?\d+)/', $line, $m)) {
                    $cp = (int) $m[1];
                    $mate = null;
                } elseif (preg_match('/score mate (-?\d+)/', $line, $m)) {
                    $mate = (int) $m[1];
                    $cp = null;
                }

                if (preg_match('/ pv (.+)$/', $line, $m)) {
                    $pv = trim($m[1]);
                }
            }

            if (str_starts_with($line, 'bestmove ')) {
                $parts = explode(' ', $line);
                $bm = $parts[1] ?? null;
                $bestMove = ($bm && $bm !== '(none)') ? $bm : null;
            }
        }

        return [
            'cp' => $cp,
            'mate' => $mate,
            'bestmove' => $bestMove,
            'pv' => $pv,
        ];
    }
    public function close(): void
    {
        if (is_resource($this->process)) {
            $this->send('quit');
            fclose($this->pipes[0]);
            fclose($this->pipes[1]);
            fclose($this->pipes[2]);
            proc_close($this->process);
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}