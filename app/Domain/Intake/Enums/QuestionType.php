<?php

namespace App\Domain\Intake\Enums;

/**
 * How a form's own question is answered.
 */
enum QuestionType: string
{
    case Text = 'text';
    case Long = 'long';
    case Choice = 'choice';
}
