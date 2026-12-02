<?php

namespace App\Services\Agents\DecisionAgents;

use App\Enums\FileHeaderType;
use Illuminate\Support\Facades\Http;

class JevAgent implements DecisionAgent
{
    const array DEFAULT_OPTIONS = [
        'string' => 'The data should be a string',
        'number' => 'The data is numeric',
        'date' => 'The data represents a specific date, not a duration or a range',
        'other' => 'The data is of another type',
    ];

    public function noul(string $prompt): bool
    {
        return false;
    }

    /**
     * @throws \Exception
     */
    public function option(string $prompt, string $question, array $options): mixed
    {
        $payload = [
            'state' => $prompt,
            'model' => 'jev-latest',
            'questions' => [
                'question_name' => [
                    'type' => 'choice',
                    'instructions' => $question,
                    'criteria' => filled($options) ? $options : self::DEFAULT_OPTIONS,
                ],
            ],
        ];

        $response = Http::jev()->post('/', $payload);
        if ($response->failed()) {
            throw new \Exception('Jev failed with status '.$response->status().': '.$response->body());
        }

        $data = $response->json();

        return $data['answers']['question_name']['confidence'] >= 0.7
            ? FileHeaderType::from($data['answers']['question_name']['choice'])
            : FileHeaderType::OTHER;

    }

    public function score(string $prompt, string $question, array $criteria): float
    {
        // TODO: Implement score() method.
        return 0.0;
    }
}
