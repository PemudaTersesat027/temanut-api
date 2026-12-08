<?php

namespace App\Services;

interface AiProvider
{
    /**
     * @return array{text: string, model: string, input_tokens: int, output_tokens: int}
     */
    public function reply(string $text, string $idempotencyKey): array;
}
