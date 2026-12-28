<?php

declare(strict_types=1);

use App\Api;
use App\Config;
use App\Database;
use App\LateProjectDetector;
use App\ProjectRepository;
use App\Response;
use App\WebhookVerifier;

require __DIR__ . '/../vendor/autoload.php';

try {
    $config = Config::load(__DIR__ . '/../.env');

    $api = new Api(
        new ProjectRepository(Database::connect($config)),
        new LateProjectDetector((float) $config->get('DAILY_CAPACITY_HOURS', '8')),
        new WebhookVerifier($config->get('WEBHOOK_SECRET')),
    );

    $headers = [];
    foreach ($_SERVER as $key => $value) {
        if (str_starts_with($key, 'HTTP_')) {
            $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
        }
    }

    $response = $api->handle(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/',
        array_map('strval', $_GET),
        $headers,
        (string) file_get_contents('php://input'),
    );
} catch (Throwable $e) {
    error_log((string) $e); // details go to the server log, never to the client
    $response = Response::error(500, 'Internal error');
}

$response->send();
