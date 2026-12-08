<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class ApiCursor
{
    public static function encode(string $scope, int $id): string
    {
        return rtrim(strtr(base64_encode(Crypt::encryptString(json_encode(['scope' => $scope, 'id' => $id], JSON_THROW_ON_ERROR))), '+/', '-_'), '=');
    }

    public static function decode(string $cursor, string $scope): int
    {
        try {
            $encoded = base64_decode(strtr($cursor, '-_', '+/'), true);
            $data = json_decode(Crypt::decryptString($encoded ?: ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $exception) {
            abort(400, 'Cursor tidak valid.');
        }

        if (! is_array($data) || ($data['scope'] ?? null) !== $scope || ! is_int($data['id'] ?? null) || $data['id'] < 1) {
            abort(400, 'Cursor tidak valid.');
        }

        return $data['id'];
    }
}
