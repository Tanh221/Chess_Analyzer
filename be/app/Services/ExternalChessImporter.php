<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class ExternalChessImporter
{
    public function fetchRecentGames(string $platform, string $username, int $limit = 15): array
    {
        $username = trim($username);

        if ($platform === 'chesscom') {
            return $this->fetchFromChessCom($username, $limit);
        }

        if ($platform === 'lichess') {
            return $this->fetchFromLichess($username, $limit);
        }

        throw new \InvalidArgumentException('Nền tảng không được hỗ trợ.');
    }

    private function fetchFromChessCom(string $username, int $limit): array
    {
        // Chess.com bắt buộc có User-Agent trong header nếu không sẽ trả về 403
        $client = Http::withHeaders([
            'User-Agent' => 'ChessAnalyzerApp/1.0 (contact@chessanalyzer.local)',
        ])
        ->when(app()->isLocal(), fn ($http) => $http->withoutVerifying())
        ->timeout(15);

        $archivesRes = $client->get("https://api.chess.com/pub/player/" . strtolower($username) . "/games/archives");
        if ($archivesRes->failed()) {
            throw new \RuntimeException("Không tìm thấy tài khoản Chess.com '{$username}'.");
        }

        $archives = $archivesRes->json('archives', []);
        if (empty($archives)) {
            return [];
        }

        // Lấy tháng gần nhất có ván đấu
        $latestUrl = end($archives);
        $gamesRes = $client->get($latestUrl);
        if ($gamesRes->failed()) {
            throw new \RuntimeException('Không thể tải danh sách ván đấu từ Chess.com.');
        }

        $rawGames = array_slice(array_reverse($gamesRes->json('games', [])), 0, $limit);

        $result = [];
        foreach ($rawGames as $g) {
            if (empty($g['pgn'])) continue;

            $white = $g['white']['username'] ?? 'White';
            $black = $g['black']['username'] ?? 'Black';
            $resStr = $this->extractHeader($g['pgn'], 'Result') ?: '*';
            $timeClass = $g['time_class'] ?? 'rapid';
            $playedAt = isset($g['end_time']) ? date('Y-m-d', $g['end_time']) : date('Y-m-d');

            $result[] = [
                'white'      => $white,
                'black'      => $black,
                'result'     => $resStr,
                'time_class' => $timeClass,
                'played_at'  => $playedAt,
                'pgn'        => $g['pgn'],
            ];
        }

        return $result;
    }

    private function fetchFromLichess(string $username, int $limit): array
    {
        $res = Http::withHeaders([
            'Accept' => 'application/x-ndjson',
        ])
        ->when(app()->isLocal(), fn ($http) => $http->withoutVerifying())
        ->timeout(15)
        ->get("https://lichess.org/api/games/user/{$username}", [
            'max'       => $limit,
            'pgnInJson' => 'true',
            'opening'   => 'true',
        ]);

        if ($res->failed()) {
            throw new \RuntimeException("Không tìm thấy tài khoản Lichess '{$username}'.");
        }

        $lines = array_filter(explode("\n", trim($res->body())));
        $result = [];

        foreach ($lines as $line) {
            $g = json_decode($line, true);
            if (empty($g['pgn'])) continue;

            $white = $g['players']['white']['user']['name'] ?? 'White';
            $black = $g['players']['black']['user']['name'] ?? 'Black';
            $winner = $g['winner'] ?? null;
            $resStr = $winner === 'white' ? '1-0' : ($winner === 'black' ? '0-1' : '1/2-1/2');

            $result[] = [
                'white'      => $white,
                'black'      => $black,
                'result'     => $resStr,
                'time_class' => $g['speed'] ?? 'rapid',
                'played_at'  => isset($g['createdAt']) ? date('Y-m-d', (int) ($g['createdAt'] / 1000)) : date('Y-m-d'),
                'pgn'        => $g['pgn'],
            ];
        }

        return $result;
    }

    private function extractHeader(string $pgn, string $tag): ?string
    {
        preg_match('/\[' . preg_quote($tag, '/') . '\s+"([^"]+)"\]/', $pgn, $m);
        return $m[1] ?? null;
    }
}