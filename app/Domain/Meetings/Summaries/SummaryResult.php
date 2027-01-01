<?php

namespace App\Domain\Meetings\Summaries;

final readonly class SummaryResult
{
    /**
     * @param  array<mixed>  $draft  as the model wrote it, not checked yet
     */
    public function __construct(public array $draft, public int $inputTokens, public int $outputTokens) {}
}
