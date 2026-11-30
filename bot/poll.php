<?php

use App\Telegram\TaskManager;
use Dotenv\Dotenv;
use GuzzleHttp\Client;
use SergiX44\Nutgram\Nutgram;

require dirname(__DIR__).'/vendor/autoload.php';

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$env = static fn (string $name): string => $_ENV[$name] ?? $_SERVER[$name] ?? (getenv($name) ?: '');

$token = trim($env('BOT_TOKEN'));
$key = $env('BOT_KEY');
$userId = filter_var($env('TELEGRAM_USER_ID'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($token === '' || $key === '' || $userId === false) {
    fwrite(STDERR, "Configure BOT_TOKEN, BOT_KEY e um TELEGRAM_USER_ID válido.\n");
    exit(1);
}

try {
    $timezone = new DateTimeZone($env('BOT_TIMEZONE') ?: 'America/Sao_Paulo');
} catch (Exception) {
    fwrite(STDERR, "Configure BOT_TIMEZONE com um fuso horário IANA válido.\n");
    exit(1);
}

$api = new Client([
    'base_uri' => rtrim($env('API_URL') ?: 'http://127.0.0.1:8000', '/').'/',
    'headers' => ['Accept' => 'application/json', 'X-Bot-Api-Key' => $key],
    'allow_redirects' => false,
    'connect_timeout' => 3,
    'timeout' => 5,
]);

$summary = new TaskManager($api, $userId, $timezone);

try {
    $bot = new Nutgram($token);
    $summary->register($bot);
    $bot->run();
} catch (Throwable) {
    fwrite(STDERR, "O polling do Telegram foi interrompido. Verifique a conexão e a configuração do bot.\n");
    exit(1);
}
