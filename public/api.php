<?php

ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED);

$bootstrap = __DIR__ . '/../includes/bootstrap.php';

if (!is_readable($bootstrap)) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode([
        'error' => 'App files not found. Deploy the full project with includes/, config.php, and data/ at the root.',
    ]);
    exit;
}

require_once $bootstrap;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $action = isset($_GET['action']) ? $_GET['action'] : '';

    switch ($action) {
        case 'state':
            $service = makeChatService($config, false);
            jsonResponse($service->getState());

        case 'switch-context':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['error' => 'Method not allowed.'], 405);
            }

            $service = makeChatService($config, false);
            jsonResponse([
                'message' => 'Context switched. Chat history preserved in the same session.',
                'state' => $service->switchContext(),
            ]);

        case 'chat':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['error' => 'Method not allowed.'], 405);
            }

            $service = makeChatService($config, true);
            $body = readJsonBody();
            $message = (string) (isset($body['message']) ? $body['message'] : '');

            jsonResponse($service->sendMessage($message));

        case 'reset':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['error' => 'Method not allowed.'], 405);
            }

            $service = makeChatService($config, false);
            jsonResponse([
                'message' => 'Session reset.',
                'state' => $service->resetSession(),
            ]);

        default:
            jsonResponse(['error' => 'Unknown action.'], 404);
    }
} catch (Throwable $exception) {
    jsonResponse(['error' => $exception->getMessage()], 500);
}
