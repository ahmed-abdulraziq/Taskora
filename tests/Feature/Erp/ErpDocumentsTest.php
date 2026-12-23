<?php

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Notifications\DocumentForClient;
use App\Domain\Erp\Notifications\QuoteAnswered;
use App\Domain\Erp\Support\DocumentPdf;
use App\Domain\Erp\Support\DocumentTotals;
use App\Domain\Erp\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/ErpHelpers.php';

/*
| Quotes and statements of dues: adding up, numbering, what can't change
| once issued, the client's link, and payments.
*/

it('adds up lines, a discount and tax to the halala', function () {
    $totals = DocumentTotals::of([
        ['quantity' => '3', 'unit_price' => '33.33', 'tax_rate' => '15'],
        ['quantity' => '1.5', 'unit_price' => '0.35', 'tax_rate' => '15'],
        ['quantity' => '2', 'unit_price' => '50', 'tax_rate' => '0'],
    ], '10');

    expect($totals)->toMatchArray([
        'subtotal' => '200.52', // 99.99 + 0.53 (0.525 rounds up) + 100
        'discount_total' => '20.05', // 10.05 + 10.00
        'net_total' => '180.47',
        'tax_total' => '13.57', // 15% of 90.47
        'total' => '194.04',
    ])->and($totals['tax_breakdown'])->toHaveCount(2)
        // The parts always make the whole.
        ->and(Money::sum(array_column($totals['tax_breakdown'], 'taxable')))->toBe($totals['net_total']);
});

it('never goes through a float', function () {
    expect(Money::sum(array_fill(0, 10, 0.1)))->toBe('1.00')
        ->and(Money::times('1.005', '100'))->toBe('100.50')
        ->and(Money::round('2.345'))->toBe('2.35')
        ->and(Money::hours(1200))->toBe('0.33')
        ->and(Money::compare('10.10', '10.1'))->toBe(0);
});

it('writes a draft and adds it up on the server', function () {
    [$owner, $company] = erpCompany(['tax_registered' => true, 'tax_rate' => '15']);
    $client = erpClient($company);

    $this->actingAs($owner)->post(route('erp.documents.store', $company), [
        'type' => 'quote', 'client_id' => $client->id, 'title' => 'Website', 'total' => '1',
        'lines' => [['description' => 'Design', 'quantity' => 2, 'unit_price' => '500'], ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => '100', 'tax_rate' => 0]],
    ])->assertSessionHasNoErrors();

    $quote = ErpDocument::query()->firstOrFail();
    expect($quote)->status->toBe(DocumentStatus::Draft)->number->toBeNull()->total->toBe('1250.00')->tax_total->toBe('150.00');

    $lines = $quote->lines()->get();
    $this->put(route('erp.documents.update', [$company, $quote]), ['lines' => [
        ['id' => $lines[1]->id, 'description' => 'Hosting', 'quantity' => 12, 'unit_price' => '10', 'tax_rate' => 0],
    ]])->assertSessionHasNoErrors();
    expect($quote->refresh()->total)->toBe('120.00')->and($quote->lines()->pluck('id')->all())->toBe([$lines[1]->id]);
});

it('charges no tax for a company that isn’t registered', function () {
    [$owner, $company] = erpCompany();

    expect(erpDraft($company, $owner, null, data: ['lines' => [['description' => 'x', 'quantity' => 1, 'unit_price' => '100', 'tax_rate' => 15]]]))
        ->total->toBe('100.00')->tax_total->toBe('0.00');
});

it('numbers documents without gaps, each kind on its own', function () {
    [$owner, $company] = erpCompany();
    [$ownerB, $other] = erpCompany();
    $client = erpClient($company);
    $first = erpIssued($company, $owner, $client);
    $deleted = erpDraft($company, $owner, $client);
    $this->actingAs($owner)->delete(route('erp.documents.destroy', [$company, $deleted]))->assertSessionHasNoErrors();

    expect($first->number)->toBe('ST-00001')
        ->and(erpIssued($company, $owner, $client)->number)->toBe('ST-00002')
        ->and(erpIssued($company, $owner, $client, 'quote')->number)->toBe('QT-00001')
        ->and(erpIssued($other, $ownerB, erpClient($other))->number)->toBe('ST-00001');
});

it('keeps an issued document as it was', function () {
    [$owner, $company] = erpCompany(['legal' => ['legal_name' => 'Seller LLC']]);
    $client = erpClient($company, 'Acme', ['payment_days' => 7, 'legal' => ['tax_number' => '300']]);
    $document = erpIssued($company, $owner, $client);
    $this->actingAs($owner);

    $this->put(route('erp.documents.update', [$company, $document]), ['title' => 'New', 'lines' => []])->assertSessionHasErrors('document');
    $this->delete(route('erp.documents.destroy', [$company, $document]))->assertSessionHasErrors('document');
    $this->post(route('erp.documents.issue', [$company, $document]))->assertSessionHasErrors('document');
    $this->get(route('erp.documents.edit', [$company, $document]))->assertRedirect(route('erp.documents.show', [$company, $document]));

    inCompany($company, fn () => $client->update(['name' => 'Renamed']));
    $this->get(route('erp.documents.show', [$company, $document]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('document.client.name', 'Acme')
        ->where('document.buyer.legal.tax_number', '300')
        ->where('document.seller.legal.legal_name', 'Seller LLC')
        ->where('document.due_on', $document->issued_on->addDays(7)->toDateString()));
});

it('issues only a document that is ready', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    $this->actingAs($owner);

    $this->post(route('erp.documents.issue', [$company, erpDraft($company, $owner, null)]))->assertSessionHasErrors('client_id');
    $this->post(route('erp.documents.issue', [$company, erpDraft($company, $owner, $client, data: ['lines' => []])]))->assertSessionHasErrors('lines');
    $this->post(route('erp.documents.issue', [$company, erpDraft($company, $owner, $client, data: ['issued_on' => now()->addDays(3)->toDateString()])]))->assertSessionHasErrors('issued_on');
    $this->post(route('erp.documents.issue', [$company, erpDraft($company, $owner, $client, data: ['due_on' => '2020-01-01'])]))->assertSessionHasErrors('due_on');

    inCompany($company, fn () => $company->fresh());
    $this->put(route('erp.settings.update', $company), ['locked_until' => now()->subDay()->toDateString()])->assertSessionHasNoErrors();
    $this->post(route('erp.documents.issue', [$company, erpDraft($company, $owner, $client, data: ['issued_on' => now()->subDays(5)->toDateString()])]))->assertSessionHasErrors('issued_on');
    expect(ErpDocument::query()->whereNotNull('number')->count())->toBe(0);
});

it('lets the client accept a quote from its link, once', function () {
    Notification::fake();
    [$owner, $company] = erpCompany();
    $client = erpClient($company, 'Acme', ['contact_email' => 'client@example.com']);
    $quote = erpDraft($company, $owner, $client, 'quote', ['title' => 'Website']);

    $this->actingAs($owner)->post(route('erp.documents.issue', [$company, $quote]), ['email' => 'client@example.com'])->assertSessionHasNoErrors();
    $quote->refresh();
    Notification::assertSentOnDemand(DocumentForClient::class, function (DocumentForClient $mail, array $channels, object $to) use ($quote) {
        return $to->routes['mail'] === 'client@example.com' && $mail->link === route('erp.shared.show', ['token' => $quote->token])
            && str_contains((string) $mail->toMail($to)->render(), (string) $quote->number);
    });

    // The company's own look isn't the client's.
    $this->get(route('erp.shared.show', $quote->token))->assertOk();
    expect($quote->refresh()->viewed_at)->toBeNull();
    auth()->logout();

    $this->get(route('erp.shared.show', $quote->token))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('erp/shared')
        ->where('document.number', 'QT-00001')
        ->where('document.total', '1000.00')
        ->missing('document.id')->missing('document.client_link')->missing('document.lines.0.project_id'));
    expect($quote->refresh()->viewed_at)->not->toBeNull();

    $this->get(route('erp.shared.show', 'wrong'))->assertNotFound();
    $this->post(route('erp.shared.respond', $quote->token), ['accept' => true, 'name' => ''])->assertSessionHasErrors('name');
    $this->post(route('erp.shared.respond', $quote->token), ['accept' => true, 'name' => 'Sara', 'note' => 'Go'])->assertSessionHasNoErrors();
    $this->post(route('erp.shared.respond', $quote->token), ['accept' => false, 'name' => 'Sara'])->assertSessionHasErrors('answer');

    expect($quote->refresh())->status->toBe(DocumentStatus::Accepted)->response_name->toBe('Sara')->response_ip->not->toBeNull();
    Notification::assertSentTo($owner, QuoteAnswered::class, fn (QuoteAnswered $mail) => str_contains((string) $mail->toMail($owner)->render(), 'Sara'));
});

it('refuses an answer to an expired quote or a statement, and closes a cancelled link', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    $quote = erpIssued($company, $owner, $client, 'quote');
    $statement = erpIssued($company, $owner, $client);

    $this->post(route('erp.shared.respond', $statement->token), ['accept' => true, 'name' => 'Sara'])->assertSessionHasErrors('answer');
    $this->travel(31)->days();
    $this->post(route('erp.shared.respond', $quote->token), ['accept' => true, 'name' => 'Sara'])->assertSessionHasErrors('answer');
    $this->actingAs($owner)->get(route('erp.quotes.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('documents.data.0.state', 'expired'));

    $this->post(route('erp.documents.void', [$company, $quote]), ['reason' => 'Mistake'])->assertSessionHasNoErrors();
    $this->get(route('erp.shared.show', $quote->token))->assertStatus(410);
    $company->forceFill(['suspended_at' => now()])->save();
    $this->get(route('erp.shared.show', $statement->token))->assertStatus(410);
});

it('makes a statement from an accepted quote, and a new draft from any document', function () {
    [$owner, $company] = erpCompany();
    $quote = erpIssued($company, $owner, erpClient($company), 'quote');
    $this->actingAs($owner);

    $this->post(route('erp.documents.copy', [$company, $quote]), ['type' => 'statement'])->assertSessionHasErrors('document');
    $quote->forceFill(['status' => 'accepted'])->save();
    $this->post(route('erp.documents.copy', [$company, $quote]), ['type' => 'statement'])->assertRedirect();
    $this->post(route('erp.documents.copy', [$company, $quote]))->assertRedirect();

    $copies = ErpDocument::query()->where('source_id', $quote->id)->orderBy('id')->get();
    expect($copies->map(fn ($d) => $d->type->value)->all())->toBe(['statement', 'quote'])
        ->and($copies[0])->total->toBe('1000.00')->number->toBeNull();
});

it('records payments up to what is owed', function () {
    [$owner, $company] = erpCompany();
    $statement = erpIssued($company, $owner, erpClient($company));
    $this->actingAs($owner);
    $pay = fn (string $amount) => $this->post(route('erp.documents.payments.store', [$company, $statement]), ['amount' => $amount, 'paid_on' => now()->toDateString(), 'method' => 'transfer']);

    $pay('400')->assertSessionHasNoErrors();
    $pay('600.01')->assertSessionHasErrors('amount');
    $this->get(route('erp.documents.show', [$company, $statement]))->assertInertia(fn (AssertableInertia $page) => $page->where('document.state', 'partial')->where('document.balance', '600.00'));
    $this->post(route('erp.documents.void', [$company, $statement]), ['reason' => 'x'])->assertSessionHasErrors('document');
    $pay('600')->assertSessionHasNoErrors();
    $this->get(route('erp.statements.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('documents.data.0.state', 'paid'));

    $payment = $statement->payments()->firstOrFail();
    $this->delete(route('erp.documents.payments.destroy', [$company, $statement, $payment]))->assertSessionHasNoErrors();
    expect($statement->refresh()->paid_total)->toBe('600.00')
        ->and(AuditLog::query()->where('action', 'like', 'erp.payment%')->orderBy('id')->pluck('action')->all())->toBe(['erp.payment_recorded', 'erp.payment_recorded', 'erp.payment_removed']);

    $quote = erpIssued($company, $owner, erpClient($company, 'Two'), 'quote');
    $this->post(route('erp.documents.payments.store', [$company, $quote]), ['amount' => '1', 'paid_on' => now()->toDateString(), 'method' => 'cash'])->assertSessionHasErrors('amount');
});

it('prints a PDF in the document’s language, for the company and the client', function (string $language) {
    [$owner, $company] = erpCompany(['tax_registered' => true, 'tax_rate' => '15', 'legal' => ['legal_name' => 'شركة النور', 'tax_number' => '310122393500003', 'city' => 'الرياض']]);
    $statement = erpIssued($company, $owner, erpClient($company), data: ['language' => $language, 'discount_percent' => 5, 'notes' => "سطر\nثانٍ"]);

    // It prints in the client's language and leaves the reader's alone.
    app()->setLocale($language === 'ar' ? 'en' : 'ar');
    $before = app()->getLocale();
    inCompany($company, fn () => app(DocumentPdf::class)->render($statement->fresh(), $company));
    expect(app()->getLocale())->toBe($before);

    $response = $this->get(route('erp.shared.pdf', $statement->token))->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
    $this->actingAs($owner)->get(route('erp.documents.pdf', [$company, $statement]))->assertOk();
})->with(['ar', 'en']);

it('says on every statement that it isn’t a tax invoice', function () {
    expect(__('erp.documents.statement', locale: 'ar'))->toBe('كشف مستحقات')
        ->and(__('erp.print.not_tax_invoice', locale: 'ar'))->toContain('ليس فاتورة ضريبية');
    // The word stays out of everything else the ERP says.
    $texts = collect(Arr::dot(trans('erp', locale: 'ar')))->except(['print.not_tax_invoice', 'mail.statement.due']);
    expect($texts->filter(fn ($text) => str_contains((string) $text, 'فاتورة'))->all())->toBe([]);
});
