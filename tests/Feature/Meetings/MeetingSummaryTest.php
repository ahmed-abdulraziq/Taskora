<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Meetings\Enums\SummaryStatus;
use App\Domain\Meetings\Jobs\WriteMeetingSummary;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingSummary;
use App\Domain\Meetings\Summaries\ClaudeSummarizer;
use App\Domain\Meetings\Summaries\MeetingSummarizer;
use App\Domain\Meetings\Summaries\SummaryException;
use App\Domain\Meetings\Summaries\SummaryRequest;
use App\Domain\Meetings\Summaries\SummaryResult;
use App\Domain\Meetings\Summaries\Transcript;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

const TALK = "سارة: هننزل النسخة الجديدة يوم الخميس.\nعمر: تمام، هجهز صفحة الأسعار قبلها بيوم.\nسارة: اتفقنا على 500 جنيه للباقة الأساسية.";

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-17 12:00', 'Africa/Cairo'));
    Notification::fake();
    config(['services.anthropic.key' => 'test-key']);

    [$this->owner, $this->company] = memberOf();
    [$this->member] = memberOf($this->company, CompanyRole::Member);
    [$this->stranger] = memberOf($this->company, CompanyRole::Member);
    $this->company->forceFill(['settings' => [...($this->company->settings ?? []), 'meetings_summaries' => true]])->save();
    $this->meeting = inCompany($this->company, function () {
        $meeting = Meeting::query()->create([
            'organizer_id' => $this->owner->id, 'title' => 'Launch', 'starts_at' => now()->subHours(2), 'ends_at' => now()->subHour(),
            'provider' => 'in_person', 'location' => 'Room', 'status' => 'scheduled', 'uid' => 'launch@test', 'minutes' => 'Written by hand.',
        ]);
        $meeting->attendees()->create(['company_id' => $this->company->id, 'user_id' => $this->member->id]);

        return $meeting;
    });
    $this->page = "/{$this->company->slug}/meetings/{$this->meeting->id}";

    $this->writer = new class implements MeetingSummarizer
    {
        public ?SummaryRequest $asked = null;

        /** @var array<mixed>|SummaryException */
        public array|SummaryException $answer = [];

        public function summarize(SummaryRequest $request): SummaryResult
        {
            $this->asked = $request;

            return $this->answer instanceof SummaryException ? throw $this->answer : new SummaryResult($this->answer, 900, 300);
        }
    };
    $this->writer->answer = [
        'minutes' => "الإطلاق\n- النسخة يوم الخميس.", 'decisions' => '- 500 جنيه للباقة الأساسية.',
        'action_items' => [
            ['title' => 'تجهيز صفحة الأسعار', 'assignee_id' => $this->member->id, 'due_on' => '2026-12-23'],
            ['title' => 'Not one of them', 'assignee_id' => $this->stranger->id, 'due_on' => '2026-02-31'],
            ['title' => '  ', 'assignee_id' => null, 'due_on' => null],
        ],
    ];
    $this->app->instance(MeetingSummarizer::class, $this->writer);
});

it('drafts the minutes, and adds only what the organizer keeps', function () {
    $this->actingAs($this->owner)->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasNoErrors();

    expect($this->writer->asked)->title->toBe('Launch')->date->toBe('Thursday 2026-12-17')->transcript->toBe(TALK)
        ->people->toBe([$this->member->id => $this->member->name]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $i) => $i
        ->where('meeting.summary.status', 'ready')->where('meeting.summary.left', 99)
        ->has('meeting.summary.draft.items', 2)
        ->where('meeting.summary.draft.items.0.assignee_id', $this->member->id)
        ->where('meeting.summary.draft.items.1.assignee_id', null)->where('meeting.summary.draft.items.1.due_on', null)
        // Nothing is in the minutes yet.
        ->where('meeting.minutes', 'Written by hand.')->has('meeting.action_items', 0));
    expect(DB::table('meeting_summaries')->value('transcript'))->toBeNull();

    $this->put("{$this->page}/summary", ['minutes' => 'Edited draft.', 'decisions' => '- 500', 'items' => [['title' => 'Prices page', 'assignee_id' => $this->member->id, 'due_on' => '2026-12-23']]])->assertSessionHasNoErrors();
    $this->get($this->page)->assertInertia(fn (AssertableInertia $i) => $i
        ->where('meeting.minutes', "Written by hand.\n\nEdited draft.")->where('meeting.decisions', '- 500')
        ->has('meeting.action_items', 1)->where('meeting.summary.status', null));
    $this->put("{$this->page}/summary", ['minutes' => 'Twice'])->assertSessionHasErrors('summary');
    expect(DB::table('meeting_summaries')->value('draft'))->toBeNull();
});

it('keeps the text encrypted while it waits, and takes one at a time', function () {
    Queue::fake();
    $this->actingAs($this->owner)->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasNoErrors();
    Queue::assertPushed(WriteMeetingSummary::class, 1);
    expect((string) DB::table('meeting_summaries')->value('transcript'))->not->toBeEmpty()->not->toContain('سارة');
    $this->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasErrors('text');

    // The worker died: it says so instead of spinning for ever.
    $this->travel(16)->minutes();
    $this->get($this->page)->assertInertia(fn (AssertableInertia $i) => $i->where('meeting.summary.status', 'failed')->where('meeting.summary.error', 'unavailable')->where('meeting.summary.left', 100));
    expect(DB::table('meeting_summaries')->value('transcript'))->toBeNull();
});

it('is off until an Owner or Admin turns it on, and gone without a key', function () {
    $this->actingAs($this->member)->post("/{$this->company->slug}/meetings/summaries", ['on' => false])->assertForbidden();
    $this->actingAs($this->owner)->post("/{$this->company->slug}/meetings/summaries", ['on' => false])->assertSessionHasNoErrors();
    $this->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasErrors('text');
    $this->get($this->page)->assertInertia(fn (AssertableInertia $i) => $i->where('meeting.summary.on', false)->where('meeting.summary.can_turn_on', true));
    $this->post("/{$this->company->slug}/meetings/summaries", ['on' => true]);
    expect(DB::table('audit_logs')->pluck('action')->all())->toContain('company.summaries_off', 'company.summaries_on');

    config(['services.anthropic.key' => null]);
    $this->get($this->page)->assertInertia(fn (AssertableInertia $i) => $i->where('meeting.summary', null));
    $this->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasErrors('text');
    expect($this->writer->asked)->toBeNull();
});

it('is only for whoever writes the minutes, before they’re sent', function () {
    $this->actingAs($this->member)->post("{$this->page}/summary", ['text' => TALK])->assertForbidden();
    $this->get($this->page)->assertInertia(fn (AssertableInertia $i) => $i->where('meeting.summary', null));
    $this->put("{$this->page}/summary", [])->assertForbidden();
    $this->delete("{$this->page}/summary")->assertForbidden();
    $this->meeting->forceFill(['minutes_closed_at' => now()])->save();
    $this->actingAs($this->owner)->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasErrors('minutes');
});

it('stops at the month’s limit, without counting ones that failed', function () {
    config(['services.anthropic.summaries_per_month' => 1]);
    $this->writer->answer = new SummaryException(SummaryException::REFUSED);
    $this->actingAs($this->owner)->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasNoErrors();
    $this->get($this->page)->assertInertia(fn (AssertableInertia $i) => $i->where('meeting.summary.error', 'refused')->where('meeting.summary.left', 1));

    $this->writer->answer = ['minutes' => 'Fine', 'decisions' => '', 'action_items' => []];
    $this->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasNoErrors();
    $this->delete("{$this->page}/summary")->assertSessionHasNoErrors();
    $this->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasErrors('text');

    $this->travelTo('2027-01-02 12:00');
    $this->post("{$this->page}/summary", ['text' => TALK])->assertSessionHasNoErrors();
});

it('refuses text that’s too short or too long', function (string $text) {
    $this->actingAs($this->owner)->post("{$this->page}/summary", ['text' => $text])->assertSessionHasErrors('text');
    expect(MeetingSummary::withoutGlobalScopes()->count())->toBe(0);
})->with(['short' => ['Hi'], 'long' => [fn () => str_repeat('كلمة ', 50_000)]]);

it('says so when the answer is empty', function () {
    $this->writer->answer = ['minutes' => '', 'decisions' => '', 'action_items' => 'nope'];
    $this->actingAs($this->owner)->post("{$this->page}/summary", ['text' => TALK]);
    expect(MeetingSummary::withoutGlobalScopes()->first())->status->toBe(SummaryStatus::Failed)->error->toBe('unusable');
});

it('does the same through the API', function () {
    Sanctum::actingAs($this->owner);
    $headers = companyHeaders($this->company);
    $url = "/api/v1/meetings/{$this->meeting->id}";
    $this->postJson("{$url}/summary", ['text' => TALK], $headers)->assertOk();
    $this->getJson($url, $headers)->assertOk()->assertJsonPath('data.summary.status', 'ready');
    $this->putJson("{$url}/summary", ['decisions' => 'Ship it'], $headers)->assertOk()->assertJsonPath('data.decisions', 'Ship it')->assertJsonPath('data.summary.status', null);
    $this->deleteJson("{$url}/summary", [], $headers)->assertOk();
});

it('takes the times and tags out of captions files', function () {
    $vtt = "WEBVTT\n\n1\n00:00:01.000 --> 00:00:03.000\n<v Sara Adel>We ship on Thursday.</v>\n\nid-2\n00:00:04.000 --> 00:00:06.000\n<i>Omar:</i> Fine.\n";
    expect(Transcript::clean($vtt))->toBe("Sara Adel: We ship on Thursday.\nOmar: Fine.")
        ->and(Transcript::clean("Budget < 500\r\nfine"))->toBe("Budget < 500\nfine");
});

/** Claude's answer, and what it was asked. */
function claudeAnswers(array|Response $answer, array &$sent): ClaudeSummarizer
{
    $response = $answer instanceof Response ? $answer : new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_sequence' => null,
        'usage' => ['input_tokens' => 1200, 'output_tokens' => 340], ...$answer,
    ]));
    $stack = HandlerStack::create(new MockHandler([$response, $response]));
    $stack->push(Middleware::history($sent));

    return new ClaudeSummarizer(new Client(['handler' => $stack, 'http_errors' => false]));
}

it('asks Claude for the draft in a fixed shape', function () {
    $sent = [];
    $request = new SummaryRequest('Launch', 'Thursday 2026-12-17', 'ar', ['Prices'], [7 => 'Omar'], TALK);
    $result = claudeAnswers(['stop_reason' => 'end_turn', 'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => '{"minutes":"M","decisions":"","action_items":[]}']]], $sent)->summarize($request);
    expect($result)->draft->toBe(['minutes' => 'M', 'decisions' => '', 'action_items' => []])->inputTokens->toBe(1200)->outputTokens->toBe(340);

    $http = $sent[0]['request'];
    $body = json_decode((string) $http->getBody(), true);
    expect($http->getHeaderLine('Authorization'))->toBe('Bearer test-key')
        ->and($body['model'])->toBe('claude-opus-5-6')
        ->and($body['max_tokens'])->toBe(16000)
        ->and($body['output_config']['effort'])->toBe('medium')
        ->and($body['output_config']['format']['schema']['additionalProperties'])->toBeFalse()
        ->and($body['fallbacks'])->toBe('default')
        ->and($body['system'])->toContain('Arabic')
        ->and($body['messages'][0]['content'])->toContain(TALK, '"id":7');
});

it('says why Claude gave no draft, without the meeting’s text', function (array|Response $answer, string $reason) {
    $sent = [];
    $request = new SummaryRequest('Launch', '2026-12-17', 'en', [], [], TALK);

    try {
        claudeAnswers($answer, $sent)->summarize($request);
        $this->fail('It should have thrown.');
    } catch (SummaryException $e) {
        expect($e->reason)->toBe($reason)->and((string) $e->getMessage())->not->toContain('سارة')->and($e->getPrevious())->toBeNull();
    }
})->with([
    'declined' => [['stop_reason' => 'refusal', 'content' => []], 'refused'],
    'cut off' => [['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => '{"minutes":"M']]], 'unusable'],
    'bad key' => [fn () => new Response(401, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"authentication_error","message":"invalid x-api-key"}}'), 'unavailable'],
]);
