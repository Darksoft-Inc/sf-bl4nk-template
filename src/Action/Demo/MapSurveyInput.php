<?php

namespace App\Action\Demo;

/**
 * The input of the demo map survey action.
 */
final class MapSurveyInput
{
    public string $note = '';

    /**
     * The survey depth: 'quick' or 'thorough'. A thorough survey costs
     * more, which the popup shows while the user fills the form.
     */
    public string $depth = 'quick';
}
