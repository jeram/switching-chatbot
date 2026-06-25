<?php

class ContextManager
{
    const CONTEXTS = [
        'color' => [
            'label' => 'Color context',
            'text' => 'My favorite color is red.',
            'keyword' => 'Red',
        ],
        'food' => [
            'label' => 'Food context',
            'text' => 'My favorite food is green apples because I love green.',
            'keyword' => 'Green',
        ],
    ];

    public function get($key): array
    {
        if (!isset(self::CONTEXTS[$key])) {
            throw new InvalidArgumentException('Unknown context key.');
        }

        return self::CONTEXTS[$key];
    }

    public function alternateKey($currentKey): string
    {
        return $currentKey === 'color' ? 'food' : 'color';
    }

    public function systemPrompt($contextKey): string
    {
        $context = $this->get($contextKey);

        return implode("\n", [
            'You are a helpful assistant in a live context-switching demo with one persistent conversation.',
            '',
            'Memory rules:',
            '- You can see every prior user and assistant message in this session.',
            '- For follow-ups about what the user said or asked earlier (pets, dogs, prior answers, "did I mention", "was it ever"), answer from conversation history.',
            '- Never claim the user did not mention something if it appears in an earlier turn.',
            '',
            'Live context tool rules:',
            '- get_context_keyword returns the CURRENT live context keyword only.',
            '- Use it only when the user asks what their favorite color is RIGHT NOW in the present.',
            '- Do NOT use the tool for historical questions ("was it ever red?", "previously", "before the switch").',
            '- For historical context questions, answer from conversation history instead.',
            '',
            'Current live context: ' . $context['text'],
        ]);
    }

    public function runTool($contextKey): array
    {
        $context = $this->get($contextKey);

        return [
            'keyword' => $context['keyword'],
            'context' => $context['text'],
        ];
    }
}
