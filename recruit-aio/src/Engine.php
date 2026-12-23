<?php
declare(strict_types=1);

namespace Aio;

interface Engine
{
    public function id(): string;

    public function model(): string;

    /** 質問文はそのまま渡す(システムプロンプトで地域を足さない)。 */
    public function ask(string $question): EngineResult;
}
