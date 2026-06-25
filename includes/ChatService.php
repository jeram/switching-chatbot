<?php

class ChatService
{
    private $store;
    private $contexts;
    private $openai;

    public function __construct(SessionStore $store, ContextManager $contexts, OpenAIClient $openai)
    {
        $this->store = $store;
        $this->contexts = $contexts;
        $this->openai = $openai;
    }

    public function getState(): array
    {
        $state = $this->store->read();
        $context = $this->contexts->get($state['context_key']);

        return [
            'context_key' => $state['context_key'],
            'context' => $context,
            'alternate_context_key' => $this->contexts->alternateKey($state['context_key']),
            'alternate_context' => $this->contexts->get($this->contexts->alternateKey($state['context_key'])),
            'messages' => $state['display_messages'],
            'conversation_id' => $state['conversation_id'],
            'message_count' => count($state['display_messages']),
        ];
    }

    public function switchContext(): array
    {
        $this->store->update(function (array $state) {
            $state['context_key'] = $this->contexts->alternateKey($state['context_key']);
            $context = $this->contexts->get($state['context_key']);

            if (!empty($state['conversation_id'])) {
                $this->openai->addConversationItems($state['conversation_id'], [
                    [
                        'type' => 'message',
                        'role' => 'developer',
                        'content' => 'Live context switched. New live context: ' . $context['text'],
                    ],
                ]);
            }

            return $state;
        });

        return $this->getState();
    }

    public function resetSession(): array
    {
        $state = $this->store->read();

        if (!empty($state['conversation_id'])) {
            try {
                $this->openai->deleteConversation($state['conversation_id']);
            } catch (Throwable $exception) {
                // Continue even if remote conversation was already removed.
            }
        }

        $conversation = $this->createConversationForContext('color');

        $this->store->write([
            'context_key' => 'color',
            'conversation_id' => $conversation['id'],
            'last_response_id' => null,
            'display_messages' => [],
        ]);

        return $this->getState();
    }

    public function sendMessage(string $userMessage): array
    {
        $userMessage = trim($userMessage);

        if ($userMessage === '') {
            throw new InvalidArgumentException('Message cannot be empty.');
        }

        $toolOutput = null;
        $assistantText = '';

        $state = $this->store->update(function (array $state) use ($userMessage, &$toolOutput, &$assistantText) {
            $state = $this->ensureConversation($state);
            $contextKey = $state['context_key'];

            $lastResponseId = isset($state['last_response_id']) ? $state['last_response_id'] : null;

            $assistantText = $this->completeWithTools(
                $state['conversation_id'],
                $contextKey,
                $userMessage,
                $toolOutput,
                $lastResponseId
            );

            $state['last_response_id'] = $lastResponseId;

            $state['display_messages'][] = [
                'role' => 'user',
                'content' => $userMessage,
            ];

            $state['display_messages'][] = [
                'role' => 'assistant',
                'content' => $assistantText,
                'tool_output' => $toolOutput,
            ];

            return $state;
        });

        $context = $this->contexts->get($state['context_key']);

        return [
            'reply' => $assistantText,
            'tool_output' => $toolOutput,
            'context_key' => $state['context_key'],
            'context' => $context,
            'conversation_id' => $state['conversation_id'],
            'messages' => $state['display_messages'],
            'message_count' => count($state['display_messages']),
        ];
    }

    private function ensureConversation(array $state): array
    {
        if (!empty($state['conversation_id'])) {
            return $state;
        }

        $conversation = $this->createConversationForContext($state['context_key']);
        $state['conversation_id'] = $conversation['id'];
        $state['last_response_id'] = null;

        return $state;
    }

    private function createConversationForContext(string $contextKey): array
    {
        $context = $this->contexts->get($contextKey);

        return $this->openai->createConversation(
            ['demo' => 'assignment-2-context-switch'],
            [
                [
                    'type' => 'message',
                    'role' => 'developer',
                    'content' => 'Session started. Initial live context: ' . $context['text'],
                ],
            ]
        );
    }

    private function completeWithTools(
        string $conversationId,
        string $contextKey,
        string $userMessage,
        &$toolOutput,
        &$lastResponseId
    ): string {
        $tools = $this->toolDefinitions();
        $instructions = $this->contexts->systemPrompt($contextKey);
        $useContextTool = $this->shouldForceContextTool($userMessage);

        $payload = [
            'conversation' => $conversationId,
            'instructions' => $instructions,
            'input' => $userMessage,
            'store' => true,
        ];

        if ($useContextTool) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = [
                'type' => 'function',
                'name' => 'get_context_keyword',
            ];
        }

        $response = $this->openai->createResponse($payload);
        $lastResponseId = isset($response['id']) ? $response['id'] : $lastResponseId;

        $guard = 0;

        while ($guard < 5) {
            $functionCalls = $this->openai->extractFunctionCalls($response);

            if ($functionCalls === []) {
                break;
            }

            $toolOutputs = [];

            foreach ($functionCalls as $functionCall) {
                $name = isset($functionCall['name']) ? $functionCall['name'] : '';

                if ($name !== 'get_context_keyword') {
                    continue;
                }

                $result = $this->contexts->runTool($contextKey);
                $toolOutput = $result['keyword'];

                $toolOutputs[] = [
                    'type' => 'function_call_output',
                    'call_id' => $functionCall['call_id'],
                    'output' => json_encode($result),
                ];
            }

            if ($toolOutputs === []) {
                break;
            }

            $response = $this->openai->createResponse([
                'conversation' => $conversationId,
                'instructions' => $instructions,
                'input' => $toolOutputs,
                'store' => true,
            ]);

            $lastResponseId = isset($response['id']) ? $response['id'] : $lastResponseId;
            $guard++;
        }

        if ($toolOutput === null && $this->shouldForceContextTool($userMessage)) {
            $result = $this->contexts->runTool($contextKey);
            $toolOutput = $result['keyword'];
        }

        $text = $this->openai->extractOutputText($response);

        return $text !== '' ? $text : ($toolOutput !== null ? (string) $toolOutput : 'No response generated.');
    }

    private function shouldForceContextTool($userMessage): bool
    {
        $message = strtolower($userMessage);

        if ($this->isHistoryOrMemoryQuestion($message)) {
            return false;
        }

        $currentStatePatterns = [
            'favorite color',
            'favourite colour',
            'favorite colour',
            'favourite color',
            'what color',
            'what colour',
            'what is my favorite',
            'what is my favourite',
            'context keyword',
            'live context',
        ];

        foreach ($currentStatePatterns as $pattern) {
            if (strpos($message, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    private function isHistoryOrMemoryQuestion($message): bool
    {
        $markers = [
            'ever',
            'previously',
            'before',
            'was it',
            'used to',
            'earlier',
            'in the past',
            'ago',
            'remember when',
            'did i mention',
            'have i mentioned',
            'what did i',
            'what did you',
            'did i say',
            'have i said',
            'pet',
            'dog',
            'cat',
            'any pets',
            'my pet',
        ];

        foreach ($markers as $marker) {
            if (strpos($message, $marker) !== false) {
                return true;
            }
        }

        return false;
    }

    private function toolDefinitions(): array
    {
        return [
            [
                'type' => 'function',
                'name' => 'get_context_keyword',
                'description' => 'Returns the keyword from the user\'s CURRENT live context right now. Only for present-tense favorite-color questions. Not for history, pets, or unrelated topics.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
            ],
        ];
    }
}
