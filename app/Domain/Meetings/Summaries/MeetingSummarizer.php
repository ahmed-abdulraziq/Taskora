<?php

namespace App\Domain\Meetings\Summaries;

interface MeetingSummarizer
{
    /**
     * @throws SummaryException
     */
    public function summarize(SummaryRequest $request): SummaryResult;
}
