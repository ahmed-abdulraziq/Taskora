<?php

use App\Domain\Companies\Actions\ExportCompanyData;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Notifications\ExpenseReviewed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/ErpHelpers.php';

/*
| Expenses: adding one with its receipt, who sees and decides, paying it
| back, and what can't change after.
*/

beforeEach(fn () => Storage::fake(config('taskora.files.disk')));

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function expenseForm(array $data = []): array
{
    return ['category' => 'travel', 'vendor' => 'Careem', 'amount' => '57.50', 'tax_amount' => '7.50', 'spent_on' => now()->subDay()->toDateString(), ...$data];
}

it('takes an expense with its receipt, seen only by its person and who decides', function () {
    [$owner, $company] = erpCompany();
    [$member] = memberOf($company, CompanyRole::Member);
    [$peer] = memberOf($company, CompanyRole::Member);

    $this->actingAs($member)->post(route('erp.expenses.store', $company), expenseForm(['receipt' => UploadedFile::fake()->image('receipt.jpg')]))->assertSessionHasNoErrors();
    $expense = Expense::query()->firstOrFail();
    expect($expense)->status->toBe(ExpenseStatus::Submitted)->amount->toBe('57.50')->receipt_name->toBe('receipt.jpg')
        ->and(app(UsageLimits::class)->storageBytesUsed($company))->toBe($expense->receipt_size);

    $this->get(route('erp.expenses.receipt', [$company, $expense]))->assertOk()->assertHeader('x-content-type-options', 'nosniff');
    $this->actingAs($owner)->get(route('erp.expenses.receipt', [$company, $expense]))->assertOk();
    $this->actingAs($peer)->get(route('erp.expenses.receipt', [$company, $expense]))->assertForbidden();
    $this->get(route('erp.expenses.index', [$company, 'view' => 'all']))->assertInertia(fn (AssertableInertia $page) => $page->has('expenses.data', 0)->where('reviews', false));
    $this->put(route('erp.expenses.update', [$company, $expense]), expenseForm())->assertForbidden();
    $this->post(route('erp.expenses.approve', [$company, $expense]))->assertForbidden();

    $zip = Storage::disk(config('taskora.files.disk'))->get(app(ExportCompanyData::class)->handle($company));
    expect(array_keys(zipEntries((string) $zip)))->toContain('receipts/'.$expense->id.'-receipt.jpg', 'data/erp_expenses.json', 'data/clients.json');
});

it('refuses bad receipts and amounts', function () {
    [$owner, $company] = erpCompany();
    $this->actingAs($owner);

    $this->post(route('erp.expenses.store', $company), expenseForm(['receipt' => UploadedFile::fake()->create('page.html', 1, 'text/html')]))->assertSessionHasErrors('receipt');
    $this->post(route('erp.expenses.store', $company), expenseForm(['tax_amount' => '60']))->assertSessionHasErrors('tax_amount');
    $this->post(route('erp.expenses.store', $company), expenseForm(['amount' => '0']))->assertSessionHasErrors('amount');
    $this->post(route('erp.expenses.store', $company), expenseForm(['spent_on' => now()->addDays(5)->toDateString()]))->assertSessionHasErrors('spent_on');
    expect(Expense::query()->count())->toBe(0)
        ->and(Storage::disk(config('taskora.files.disk'))->allFiles())->toBe([]);
});

it('goes on a project its person can see', function () {
    [$owner, $company] = erpCompany();
    [$member] = memberOf($company, CompanyRole::Member);
    $project = makeProject($company, $owner);

    $this->actingAs($member)->post(route('erp.expenses.store', $company), expenseForm(['project_id' => $project->id]))->assertSessionHasErrors('project_id');
    addToProject($project, $member);
    $this->post(route('erp.expenses.store', $company), expenseForm(['project_id' => $project->id, 'billable' => true]))->assertSessionHasNoErrors();
    $this->post(route('erp.expenses.store', $company), expenseForm(['billable' => true]))->assertSessionHasNoErrors();
    expect(Expense::query()->orderBy('id')->pluck('billable')->all())->toBe([true, false]);
});

it('is decided by the direct manager or an accountant, never by its own person', function () {
    Notification::fake();
    [$owner, $company] = erpCompany();
    [$admin] = memberOf($company, CompanyRole::Admin);
    [$manager] = memberOf($company, CompanyRole::Manager);
    [$member] = memberOf($company, CompanyRole::Member);
    $company->memberships()->where('user_id', $member->id)->update(['manager_id' => $manager->id]);
    $make = fn ($user) => inCompany($company, fn () => Expense::query()->create(['user_id' => $user->id, 'category' => 'meals', 'currency' => 'SAR', 'amount' => '20', 'spent_on' => now()->toDateString(), 'status' => 'submitted']));
    [$theirs, $second, $adminOwn, $ownerOwn] = [$make($member), $make($member), $make($admin), $make($owner)];

    $this->actingAs($admin)->post(route('erp.expenses.approve', [$company, $adminOwn]))->assertForbidden();
    $this->get(route('erp.expenses.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('filters.view', 'review')->where('waiting', 3)->has('expenses.data', 3));
    $this->actingAs($manager)->get(route('erp.expenses.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('waiting', 2));
    $this->post(route('erp.expenses.approve', [$company, $adminOwn]))->assertForbidden();
    $this->post(route('erp.expenses.approve', [$company, $theirs]))->assertSessionHasNoErrors();
    $this->post(route('erp.expenses.approve', [$company, $theirs]))->assertSessionHasErrors('expense');
    $this->post(route('erp.expenses.reject', [$company, $second]), ['note' => ''])->assertSessionHasErrors('note');
    $this->post(route('erp.expenses.reject', [$company, $second]), ['note' => 'No receipt'])->assertSessionHasNoErrors();
    Notification::assertSentTo($member, ExpenseReviewed::class, fn (ExpenseReviewed $mail) => str_contains((string) $mail->toMail($member)->render(), 'No receipt'));
    // Paying back is for whoever runs everyone's expenses.
    $this->post(route('erp.expenses.reimburse', [$company, $theirs]))->assertForbidden();
    $this->actingAs($owner)->post(route('erp.expenses.approve', [$company, $ownerOwn]))->assertSessionHasNoErrors();
    $this->post(route('erp.expenses.reimburse', [$company, $theirs]))->assertSessionHasNoErrors();
    expect($theirs->refresh()->status)->toBe(ExpenseStatus::Reimbursed);

    // Changing one that was sent back sends it in again.
    $this->actingAs($member)->put(route('erp.expenses.update', [$company, $second]), expenseForm(['receipt' => UploadedFile::fake()->image('r.png')]))->assertSessionHasNoErrors();
    expect($second->refresh())->status->toBe(ExpenseStatus::Submitted)->review_note->toBeNull();
    $this->put(route('erp.expenses.update', [$company, $theirs]), expenseForm())->assertSessionHasErrors('expense');
    $this->delete(route('erp.expenses.destroy', [$company, $theirs]))->assertSessionHasErrors('expense');
    $this->delete(route('erp.expenses.destroy', [$company, $second]))->assertSessionHasNoErrors();
    expect(Storage::disk(config('taskora.files.disk'))->allFiles())->toBe([]);
});

it('takes an approval back, and leaves a closed period alone', function () {
    [$owner, $company] = erpCompany();
    $this->actingAs($owner)->post(route('erp.expenses.store', $company), expenseForm(['spent_on' => '2026-01-10']));
    $expense = Expense::query()->firstOrFail();
    $this->post(route('erp.expenses.approve', [$company, $expense]));
    $this->post(route('erp.expenses.reopen', [$company, $expense]))->assertSessionHasNoErrors();
    expect($expense->refresh()->status)->toBe(ExpenseStatus::Submitted);

    $this->put(route('erp.settings.update', $company), ['locked_until' => '2026-01-31'])->assertSessionHasNoErrors();
    $this->post(route('erp.expenses.approve', [$company, $expense]))->assertSessionHasErrors('expense');
    $this->put(route('erp.expenses.update', [$company, $expense]), expenseForm())->assertSessionHasErrors('spent_on');
    $this->delete(route('erp.expenses.destroy', [$company, $expense]))->assertSessionHasErrors('expense');
    $this->post(route('erp.expenses.store', $company), expenseForm(['spent_on' => '2026-01-31']))->assertSessionHasErrors('spent_on');
    $this->post(route('erp.expenses.store', $company), expenseForm(['spent_on' => '2026-02-01']))->assertSessionHasNoErrors();
});
