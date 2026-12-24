<?php

namespace App\Chat\Ai;

/** The model's final answer and what it used, for the daily budget. */
final class ModelReply
{
    public function __construct(
        public readonly string $text,
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly int $cacheReadTokens = 0,
        public readonly int $cacheWriteTokens = 0,
        /** The model declined to answer (for safety reasons). */
        public readonly bool $refused = false,
    ) {}
}
