<?php

namespace App\Domain\Meetings\Summaries;

/**
 * What a summary is written from, and nothing else about the company.
 */
final readonly class SummaryRequest
{
    /**
     * @param  'ar'|'en'  $language
     * @param  list<string>  $agenda
     * @param  array<int, string>  $people  who an action item can go to, by user id
     */
    public function __construct(
        public string $title,
        public string $date,
        public string $language,
        public array $agenda,
        public array $people,
        public string $transcript,
    ) {}
}
