<?php
declare(strict_types=1);

namespace Aio;

final class EngineResult
{
    /**
     * @param list<string> $citations 出典URL(重複なし、元の順)
     */
    public function __construct(
        public readonly string $body,
        public readonly array $citations,
        public readonly string $modelVersion,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly int $searchCalls,
        public readonly string $rawJson,
    ) {
    }
}
