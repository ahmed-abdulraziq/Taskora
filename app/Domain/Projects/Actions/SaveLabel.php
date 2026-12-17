<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Project;

class SaveLabel
{
    /**
     * @param  array{name: string, color: string}  $data
     */
    public function handle(Project $project, array $data, ?Label $label = null): Label
    {
        $label ??= new Label(['company_id' => $project->company_id, 'project_id' => $project->id]);
        $label->fill(['name' => $data['name'], 'color' => $data['color']])->save();

        return $label;
    }
}
