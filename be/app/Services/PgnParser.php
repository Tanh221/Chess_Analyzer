<?php

namespace App\Services;

class PgnParser
{
    public static function extractHeaders(string $pgn): array
    {
        $headers = [];
        if (preg_match_all('/\[(\w+)\s+"([^"]*)"\]/', $pgn, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $val = trim($m[2]);
                $headers[$m[1]] = ($val !== '' && $val !== '?') ? $val : null;
            }
        }
        return $headers;
    }

    /**
     * Trả về mảng danh sách nước đi SAN sạch, ví dụ: ['e4', 'e5', 'Nf3', 'Nc6', ...]
     */
    public static function extractMoves(string $pgn): array
    {
        // 1. Xóa toàn bộ dòng header [Tag "Value"]
        $body = preg_replace('/\[[^\]]*\]/', ' ', $pgn);

        // 2. Xóa toàn bộ comment trong ngoặc nhọn {[%clk 0:09:59]} của Chess.com/Lichess
        $body = preg_replace('/\{[^}]*\}/', ' ', $body);

        // 3. Xóa các biến phụ trong ngoặc đơn (nếu có)
        while (preg_match('/\([^()]*\)/', $body)) {
            $body = preg_replace('/\([^()]*\)/', ' ', $body);
        }

        // 4. Xóa NAG annotations ($1, $2, ...) và ký hiệu kết quả cuối ván
        $body = preg_replace('/\$\d+/', ' ', $body);
        $body = preg_replace('/\b(1-0|0-1|1\/2-1\/2|\*)\b/', ' ', $body);

        // 5. Xóa số thứ tự nước đi dạng "1." hoặc "1..." hoặc "12..."
        $body = preg_replace('/\b\d+\.+/', ' ', $body);

        // 6. Tách thành mảng nước đi và lọc bỏ ký tự thừa (!, ?)
        $tokens = preg_split('/\s+/', trim($body), -1, PREG_SPLIT_NO_EMPTY);
        $moves = [];

        foreach ($tokens as $token) {
            $cleanMove = rtrim($token, '!?');
            if ($cleanMove !== '') {
                $moves[] = $cleanMove;
            }
        }

        return $moves;
    }
}