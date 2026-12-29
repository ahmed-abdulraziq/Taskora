<?php

return [
    'created' => 'Sprint planned.',
    'deleted' => 'Sprint deleted. Its tasks are back in the backlog.',
    'started' => ':name started.',
    'completed' => '{0} :name completed.|{1} :name completed. :count unfinished task moved on.|[2,*] :name completed. :count unfinished tasks moved on.',
    'errors' => [
        'completed' => 'A completed sprint can’t be changed.',
        'ends_before_start' => 'The sprint must end on or after the day it starts.',
        'delete_started' => 'Only a planned sprint can be deleted. Complete a running sprint instead.',
        'not_planned' => 'Only a planned sprint can be started.',
        'not_active' => 'Only the running sprint can be completed.',
        'one_active' => 'Another sprint of this project is running. Complete it first.',
        'ends_in_past' => 'This sprint’s end date has passed. Change it before starting.',
        'move_to' => 'Unfinished tasks can only move to a planned sprint of this project.',
    ],
];
