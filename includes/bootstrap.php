<?php

$config = require __DIR__ . '/../config.php';

require_once __DIR__ . '/SessionStore.php';
require_once __DIR__ . '/ContextManager.php';
require_once __DIR__ . '/OpenAIClient.php';
require_once __DIR__ . '/ChatService.php';

function jsonResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '', true);

    return is_array($decoded) ? $decoded : [];
}

function makeChatService(array $config, bool $requireApiKey = true): ChatService
{
    if ($requireApiKey && $config['openai_api_key'] === '') {
        throw new RuntimeException('OPENAI_API_KEY is not configured.');
    }

    return new ChatService(
        new SessionStore($config['data_file']),
        new ContextManager(),
        new OpenAIClient($config['openai_api_key'] ?: 'unused', $config['openai_model'])
    );
}
