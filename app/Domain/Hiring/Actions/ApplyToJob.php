<?php

namespace App\Domain\Hiring\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Hiring\Enums\HiringStage;
use App\Domain\Hiring\Models\JobApplication;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Notifications\ApplicationReceived;
use App\Domain\Hiring\Notifications\JobApplied;
use App\Domain\Hiring\Support\Hiring;
use App\Domain\Intake\Support\Questions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Takes an application from someone without an account: keeps it with
 * the CV, tells whoever hires, and tells the person it arrived. Runs
 * inside the job's company.
 */
class ApplyToJob
{
    public const MAILS_A_DAY = 3;

    public function __construct(private Hiring $hiring, private PrivateUploads $uploads) {}

    /**
     * @param  array<string, mixed>  $data  validated by HiringRules::application()
     */
    public function handle(Company $company, JobOpening $job, array $data, UploadedFile $cv): JobApplication
    {
        $email = Str::lower(trim((string) $data['email']));
        $again = $job->applications()->where('email', $email)->exists();
        $file = $this->uploads->store($company->id, $cv, 'hiring/cvs', 'cv');

        try {
            $application = JobApplication::query()->create([
                'company_id' => $company->id,
                'job_opening_id' => $job->id,
                'name' => trim((string) $data['name']),
                'email' => $email,
                'phone' => $data['phone'],
                'link' => $data['link'] ?? null,
                'message' => $data['message'] ?? null,
                'answers' => Questions::answers($job->questions, $data['answers'] ?? []),
                'stage' => HiringStage::New,
                ...collect($file)->mapWithKeys(fn ($value, $key) => ['cv_'.$key => $value])->all(),
            ]);
        } catch (Throwable $e) {
            $this->uploads->forget($file['disk'], $file['path']);

            throw $e;
        }

        $owner = $this->hiring->responsible($job);
        $owner?->notify((new JobApplied($application, $job->title, $company->slug))->locale($owner->locale ?? $company->locale));

        // Once for each job, and a few a day for one address across every
        // company's jobs, so these pages can't be used to flood an inbox.
        if (! $again && RateLimiter::attempt('application-mail:'.hash('sha256', $email), self::MAILS_A_DAY, fn () => true, 86400)) {
            Notification::route('mail', $email)->notify((new ApplicationReceived($job->title, $company->name))->locale(app()->getLocale()));
        }

        return $application;
    }
}
