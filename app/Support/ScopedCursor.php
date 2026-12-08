<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Crypt;

class ScopedCursor
{
    public static function encode(string $scope, Cursor $cursor): string
    {
        $value = Crypt::encryptString(json_encode(['scope' => $scope, 'cursor' => $cursor->encode()], JSON_THROW_ON_ERROR));

        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function decode(string $scope, string $encoded): Cursor
    {
        try {
            $value = base64_decode(strtr($encoded, '-_', '+/'), true);
            $data = json_decode(Crypt::decryptString($value ?: ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $exception) {
            abort(400, 'Cursor tidak valid.');
        }

        $cursor = isset($data['cursor']) ? Cursor::fromEncoded($data['cursor']) : null;
        if (! is_array($data) || ($data['scope'] ?? null) !== $scope || ! $cursor) {
            abort(400, 'Cursor tidak valid.');
        }

        return $cursor;
    }
}
