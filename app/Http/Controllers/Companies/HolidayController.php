<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\ManageHolidays;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Holiday;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Company settings → Holidays (T-118): the company's public holidays.
 */
class HolidayController extends Controller
{
    public function store(Request $request, Company $company, ManageHolidays $holidays): RedirectResponse
    {
        Gate::authorize('update', $company);

        /** @var array{name: string, starts_on: string, ends_on?: string|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $holiday = $holidays->add($company, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.holidays.added', ['name' => $holiday->name])]);

        return back();
    }

    public function destroy(Request $request, Company $company, Holiday $holiday, ManageHolidays $holidays): RedirectResponse
    {
        Gate::authorize('update', $company);

        $holidays->remove($holiday, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.holidays.removed', ['name' => $holiday->name])]);

        return back();
    }
}
