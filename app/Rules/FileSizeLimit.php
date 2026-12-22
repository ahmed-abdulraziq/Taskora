<?php

namespace App\Rules;

use App\Domain\Companies\Models\PlanLimit;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

/**
 * Refuses an upload, or a list of them, when a file is bigger than the
 * company's plan allows, before any of them is stored (H9). Storing each
 * file checks again, with the storage that's left.
 */
class FileSizeLimit implements ValidationRule
{
    public function __construct(private int $megabytes) {}

    /**
     * The limit of the company the request works in.
     */
    public static function forCurrentCompany(): self
    {
        $company = app(CurrentCompany::class)->get();

        return new self($company
            ? app(UsageLimits::class)->limitsFor($company)['max_file_size_mb']
            : (int) PlanLimit::default()->max_file_size_mb);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (Arr::wrap($value) as $file) {
            if ($file instanceof UploadedFile && (int) $file->getSize() > $this->megabytes * 1048576) {
                $fail(__('files.errors.file_too_big', ['name' => $file->getClientOriginalName(), 'limit' => $this->megabytes]));

                return;
            }
        }
    }
}
