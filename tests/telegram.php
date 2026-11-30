<?php

use App\Telegram\DailySummary;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use SergiX44\Nutgram\Nutgram;

require dirname(__DIR__).'/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$userId = 12345678901;
$timezone = new DateTimeZone('America/Sao_Paulo');
$history = [];
$stack = HandlerStack::create(new MockHandler([
    new Response(body: '{"todos":[{"title":"Revisar agenda","state":"todo"}]}'),
    new Response(body: '{"habits":[{"title":"Ler","status":"pending"}]}'),
    new Response(status: 503),
]));
$stack->push(Middleware::history($history));
$api = new Client([
    'handler' => $stack,
    'base_uri' => 'http://fastzero_app:8000/',
    'headers' => ['X-Bot-Api-Key' => 'test-key'],
]);

$bot = Nutgram::fake();
$summary = new DailySummary($api, $userId, $timezone);
$bot->onCommand('start', [$summary, 'start']);
$bot->onCommand('hoje', [$summary, 'handle']);

foreach ([[$userId + 1, 'private'], [$userId, 'group']] as [$sender, $type]) {
    $bot->hearMessage(['from' => ['id' => $sender], 'chat' => ['type' => $type], 'text' => '/hoje'])->reply();
    check($history === [] && $bot->getRequestHistory() === [], 'A mensagem não autorizada gerou uma requisição.');
}

$message = ['from' => ['id' => $userId], 'chat' => ['type' => 'private'], 'text' => '/hoje'];
$bot->hearMessage(array_replace($message, ['text' => '/start']))->reply();
check(count($bot->getRequestHistory()) === 1 && $history === [], 'O comando /start deve responder sem consultar a API.');
$bot->hearMessage($message)->reply();
check(count($history) === 2, 'Esperava duas chamadas à API.');
foreach (['/todos/schedule', '/habits/daily'] as $index => $path) {
    $request = $history[$index]['request'];
    parse_str($request->getUri()->getQuery(), $query);
    check($request->getUri()->getPath() === $path, 'A rota consultada está incorreta.');
    check($request->getHeaderLine('X-Bot-Api-Key') === 'test-key', 'A chave da API não foi enviada.');
    check($query['telegram_id'] === (string) $userId, 'O filtro de usuário não foi enviado.');
    check($query['date'] === (new DateTimeImmutable('now', $timezone))->format('Y-m-d'), 'A data consultada está incorreta.');
}

$requests = $bot->getRequestHistory();
check(count($requests) === 1, 'Esperava uma mensagem do Telegram.');
$body = json_decode((string) $requests[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
check(str_contains($body['text'], 'Revisar agenda (a fazer)'), 'A tarefa não apareceu no resumo.');
check(str_contains($body['text'], 'Ler (pendente)'), 'O hábito não apareceu no resumo.');

$bot->hearMessage($message)->reply();
$requests = $bot->getRequestHistory();
check(count($requests) === 1, 'Esperava uma mensagem quando a API falha.');
$body = json_decode((string) $requests[0]['request']->getBody(), true, flags: JSON_THROW_ON_ERROR);
check(str_contains($body['text'], 'Não consegui consultar'), 'A falha da API não foi informada.');

echo "Testes do bot passaram.\n";
