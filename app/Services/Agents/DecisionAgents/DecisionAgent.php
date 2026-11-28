<?php

namespace App\Services\Agents\DecisionAgents;

interface DecisionAgent
{
    public function noul(string $prompt): bool;

    public function option(string $prompt, string $question, array $options): mixed;

    public function score(string $prompt, string $question, array $criteria): float;
}
