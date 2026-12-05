<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Analysis model
    |--------------------------------------------------------------------------
    |
    | The Laravel AI provider (see config/ai.php in the laravel/ai package) and
    | model Clara T. uses to answer questions. Leave the model empty to use the
    | provider's default text model.
    |
    */

    'provider' => env('CLARA_AI_PROVIDER', 'anthropic'),

    'model' => env('CLARA_AI_MODEL'),

    /*
    |--------------------------------------------------------------------------
    | Agent limits
    |--------------------------------------------------------------------------
    |
    | max_steps caps the tool-use loop (queries + artifacts) for one reply.
    | history is how many earlier messages are sent back to the model.
    |
    */

    'max_steps' => (int) env('CLARA_MAX_STEPS', 12),

    'timeout' => (int) env('CLARA_TIMEOUT', 120),

    'history' => (int) env('CLARA_HISTORY_MESSAGES', 20),

    /*
    |--------------------------------------------------------------------------
    | Figure verification
    |--------------------------------------------------------------------------
    |
    | When enabled, figures in Clara T.'s reply are checked against the values her
    | queries returned. If any can't be traced to the file, she is asked to
    | revise once; anything still unverified is flagged to the user.
    |
    */

    'verify_figures' => (bool) env('CLARA_VERIFY_FIGURES', true),

];
