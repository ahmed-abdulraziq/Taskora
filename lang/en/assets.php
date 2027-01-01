<?php

return [
    'errors' => [
        'has_history' => 'Someone has had it, so it can’t be deleted. Take it out of use instead.',
        'held' => 'Someone has it now. Take it back first.',
        'retired' => 'It’s out of use. Put it back in use first.',
        'not_held' => 'Nobody has it now.',
        'person' => 'Choose someone who works in the company.',
        'due' => 'The return date is before the day it was given.',
        'returned' => 'It can’t be returned before the day it was given.',
        'future' => 'Choose today or an earlier day.',
    ],
    'mail' => [
        'given_subject' => 'You were given: :asset',
        'given' => ':company gave you “:asset”. Open the Equipment page and confirm you got it.',
        'given_due' => 'It’s to be returned by :date.',
        'due_subject' => 'Time to return: :asset',
        'due' => '“:asset” is to be returned by :date. Arrange it with whoever looks after equipment.',
        'open' => 'Open equipment',
    ],
];
