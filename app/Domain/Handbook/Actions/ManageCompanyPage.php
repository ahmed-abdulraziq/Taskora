<?php

namespace App\Domain\Handbook\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Handbook\Enums\PageKind;
use App\Domain\Handbook\Models\CompanyPage;
use App\Domain\Handbook\Models\CompanyPageRead;
use App\Domain\Handbook\Notifications\PageToRead;
use App\Domain\Handbook\Support\Readers;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Writes the handbook and announcements, and keeps who read them.
 */
class ManageCompanyPage
{
    public function __construct(private Readers $readers) {}

    /**
     * @param  array<string, mixed>  $data  validated by HandbookRules::page()
     */
    public function create(Company $company, User $author, array $data): CompanyPage
    {
        $page = CompanyPage::query()->create([...$this->checked($data), 'kind' => $data['kind'], 'company_id' => $company->id, 'created_by' => $author->id]);
        $this->announce($company, $page, $data, true);

        return $page;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Company $company, CompanyPage $page, array $data): CompanyPage
    {
        $wasPublished = $page->published_at;
        $page->fill($this->checked($data));

        if ($page->published_at && $wasPublished) {
            $page->published_at = $wasPublished;
        }

        $page->save();

        // It changed enough for people to read it again.
        if ($data['read_again'] ?? false) {
            $page->reads()->delete();
        }

        $this->announce($company, $page, $data, $wasPublished === null || ($data['read_again'] ?? false));

        return $page;
    }

    public function delete(CompanyPage $page): void
    {
        $page->delete();
    }

    /**
     * Whoever opens it has read it, unless it asks them to say so.
     */
    public function opened(CompanyPage $page, User $reader): void
    {
        if ($page->published_at) {
            CompanyPageRead::query()->insertOrIgnore([['company_id' => $page->company_id, 'company_page_id' => $page->id, 'user_id' => $reader->id, 'read_at' => now()]]);
        }
    }

    public function confirm(CompanyPage $page, User $reader): void
    {
        $this->opened($page, $reader);
        $page->reads()->where('user_id', $reader->id)->whereNull('confirmed_at')->update(['confirmed_at' => now()]);
    }

    /**
     * Emails whoever hasn't read it yet.
     *
     * @return int how many
     */
    public function remind(Company $company, CompanyPage $page): int
    {
        if (! $page->published_at) {
            throw ValidationException::withMessages(['page' => __('handbook.errors.draft')]);
        }

        $done = $page->reads()->when($page->confirm, fn ($q) => $q->whereNotNull('confirmed_at'))->pluck('user_id');
        $left = $this->readers->audience($page)->whereNotIn('user_id', $done);

        foreach ($left as $member) {
            $member->user->notify((new PageToRead($page->id, $page->title, $page->kind, $company->name, $company->slug))->locale($member->user->locale ?? $company->locale));
        }

        return $left->count();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function announce(Company $company, CompanyPage $page, array $data, bool $news): void
    {
        if ($news && $page->published_at && ($data['email'] ?? false)) {
            $this->remind($company, $page);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function checked(array $data): array
    {
        $department = $data['department_id'] ?? null;

        if ($department !== null && ! Department::query()->whereKey($department)->exists()) {
            throw ValidationException::withMessages(['department_id' => __('handbook.errors.department')]);
        }

        $handbook = ($data['kind'] ?? null) === PageKind::Handbook->value;

        return [
            'title' => $data['title'],
            'body' => $data['body'],
            'section' => $handbook ? ($data['section'] ?? null) : null,
            'pinned' => ! $handbook && ($data['pinned'] ?? false),
            'confirm' => (bool) ($data['confirm'] ?? false),
            'one_department' => $department !== null,
            'department_id' => $department,
            'published_at' => ($data['published'] ?? true) ? now() : null,
        ];
    }
}
