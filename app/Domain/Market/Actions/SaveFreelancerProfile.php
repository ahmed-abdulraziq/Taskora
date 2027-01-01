<?php

namespace App\Domain\Market\Actions;

use App\Domain\Market\Enums\VerifyKind;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Support\Skills;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A freelancer's own page: what they do and what they did before.
 */
class SaveFreelancerProfile
{
    /**
     * @param  array<string, mixed>  $data  validated by MarketRules::profile()
     */
    public function handle(User $user, array $data): FreelancerProfile
    {
        $profile = FreelancerProfile::query()->firstOrNew(['user_id' => $user->id]);
        $profile->fill([
            // Kept from then on, so links to the page don't break.
            'slug' => $profile->slug ?? $this->slug($user),
            'headline' => trim((string) $data['headline']),
            'specialty' => $data['specialty'],
            'skills' => Skills::clean($data['skills'] ?? []),
            'bio' => trim((string) $data['bio']),
            'city' => $data['city'] ?? null,
            'works' => array_map(fn (array $work) => [
                'title' => trim((string) $work['title']),
                'text' => $work['text'] ?? null,
                'url' => $work['url'] ?? null,
            ], array_values($data['works'] ?? [])),
            'published' => (bool) $data['published'],
            'available' => (bool) $data['available'],
        ])->save();

        return $profile;
    }

    /**
     * Asks the platform to check who they are. Only the number is kept.
     */
    public function verify(FreelancerProfile $profile, VerifyKind $kind, string $number): void
    {
        if (in_array($profile->verify_status, ['pending', 'approved'], true)) {
            throw ValidationException::withMessages(['number' => __('market.errors.verifying')]);
        }

        $profile->forceFill(['verify_kind' => $kind, 'verify_number' => trim($number), 'verify_status' => 'pending', 'verified_at' => null])->save();
    }

    /**
     * From the name, or a number for a name with no Latin letters.
     */
    private function slug(User $user): string
    {
        $base = Str::limit(Str::slug(Str::ascii($user->name)), 40, '') ?: 'freelancer';
        $slug = $base;

        while (FreelancerProfile::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.random_int(100, 99999);
        }

        return $slug;
    }
}
