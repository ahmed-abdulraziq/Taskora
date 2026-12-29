<?php

return [
    'created' => 'Task :ref created.',
    'deleted' => 'Task deleted.',

    'errors' => [
        'repeat_subtask' => 'Only a task can repeat. Its subtasks come with it.',
        'repeat_ends' => 'The next one is on :day. End it on that day or later.',
        'invalid_parent' => 'A subtask must belong to a task of the same project, and can’t have subtasks of its own.',
        'unknown_status' => 'This status isn’t part of the project.',
        'unknown_milestone' => 'This milestone isn’t part of the project.',
        'unknown_sprint' => 'Pick a planned or running sprint of this project.',
        'unknown_label' => 'This label isn’t part of the project.',
        'dependency_self' => 'A task can’t wait for itself or for a task of another company.',
        'dependency_cycle' => 'This would make a loop: that task already waits for this one.',
    ],
];
