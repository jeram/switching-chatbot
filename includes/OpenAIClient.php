<?php

class OpenAIClient
{
    private $apiKey;
    private $model;
    private $baseUrl = 'https://api.openai.com/v1';

    public function __construct($apiKey, $model)
    {
        $this->apiKey = $apiKey;
        $this->model = $model;
    }

    public function createConversation(array $metadata = [], array $items = []): array
    {
        $payload = [];

        if ($metadata !== []) {
            $payload['metadata'] = $metadata;
        }

        if ($items !== []) {
            $payload['items'] = $items;
        }

        return $this->request('POST', $this->baseUrl . '/conversations', $payload);
    }

    public function deleteConversation($conversationId): void
    {
        $this->request('DELETE', $this->baseUrl . '/conversations/' . rawurlencode($conversationId));
    }

    public function addConversationItems($conversationId, array $items): void
    {
        $this->request(
            'POST',
            $this->baseUrl . '/conversations/' . rawurlencode($conversationId) . '/items',
            ['items' => $items]
        );
    }

    public function createResponse(array $payload): array
    {
        if (!isset($payload['model'])) {
            $payload['model'] = $this->model;
        }

        return $this->request('POST', $this->baseUrl . '/responses', $payload);
    }

    public function extractOutputText(array $response): string
    {
        if (!empty($response['output_text']) && is_string($response['output_text'])) {
            return trim($response['output_text']);
        }

        $parts = [];

        if (!empty($response['output']) && is_array($response['output'])) {
            foreach ($response['output'] as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $type = isset($item['type']) ? $item['type'] : '';

                if ($type === 'message' && !empty($item['content']) && is_array($item['content'])) {
                    foreach ($item['content'] as $contentPart) {
                        if (!is_array($contentPart)) {
                            continue;
                        }

                        if (
                            (isset($contentPart['type']) ? $contentPart['type'] : '') === 'output_text'
                            && isset($contentPart['text'])
                        ) {
                            $parts[] = $contentPart['text'];
                        }
                    }
                }
            }
        }

        $text = trim(implode("\n", $parts));

        return $text !== '' ? $text : 'No response generated.';
    }

    public function extractFunctionCalls(array $response): array
    {
        $calls = [];

        if (empty($response['output']) || !is_array($response['output'])) {
            return $calls;
        }

        foreach ($response['output'] as $item) {
            if (!is_array($item)) {
                continue;
            }

            if ((isset($item['type']) ? $item['type'] : '') === 'function_call') {
                $calls[] = $item;
            }
        }

        return $calls;
    }

    private function request($method, $url, $payload = null): array
    {
        $ch = curl_init($url);

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 120,
        ];

        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = json_encode($payload !== null ? $payload : new stdClass());
        } elseif ($method === 'DELETE') {
            $options[CURLOPT_CUSTOMREQUEST] = 'DELETE';
        } else {
            throw new InvalidArgumentException('Unsupported HTTP method: ' . $method);
        }

        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        if ($body === false) {
            throw new RuntimeException('OpenAI request failed: ' . $error);
        }

        if ($status === 204) {
            return [];
        }

        $decoded = json_decode($body, true);

        if ($status >= 400) {
            $message = 'Unknown OpenAI API error.';

            if (is_array($decoded) && isset($decoded['error']['message'])) {
                $message = $decoded['error']['message'];
            }

            throw new RuntimeException($message);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Unable to decode OpenAI response.');
        }

        return $decoded;
    }
}
