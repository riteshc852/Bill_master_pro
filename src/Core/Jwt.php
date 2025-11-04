<?php
declare(strict_types=1);

namespace Core;

class Jwt {
    private string $secret;

    public function __construct(string $secret) { $this->secret = $secret; }

    public function sign(array $payload): string {
        $header = ['typ'=>'JWT','alg'=>'HS256'];
        $segments = [
            $this->b64(json_encode($header, JSON_UNESCAPED_UNICODE)),
            $this->b64(json_encode($payload, JSON_UNESCAPED_UNICODE)),
        ];
        $signature = hash_hmac('sha256', implode('.', $segments), $this->secret, true);
        $segments[] = $this->b64($signature);
        return implode('.', $segments);
    }

    public function verify(string $token): ?array {
        $parts = explode('.', $token);
        if (count($parts) !== 3) return null;
        [$h, $p, $s] = $parts;
        $expected = $this->b64(hash_hmac('sha256', "$h.$p", $this->secret, true));
        if (!hash_equals($expected, $s)) return null;
        $payload = json_decode($this->ub64($p), true);
        if (!is_array($payload)) return null;
        if (isset($payload['exp']) && time() >= (int)$payload['exp']) return null;
        return $payload;
    }

    private function b64(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function ub64(string $data): string {
        $remainder = strlen($data) % 4;
        if ($remainder) $data .= str_repeat('=', 4 - $remainder);
        return base64_decode(strtr($data, '-_', '+/')) ?: '';
    }
}



