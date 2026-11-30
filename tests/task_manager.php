<?php

require dirname(__DIR__).'/vendor/autoload.php';

use App\Telegram\TaskManager;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use SergiX44\Nutgram\Nutgram;

$history = [];
$stack = HandlerStack::create(new MockHandler([new Response(200, [], '{"id":42}')]));
$stack->push(Middleware::history($history));
$bot = Nutgram::fake();
$manager = new TaskManager(new Client(['base_uri' => 'http://api/', 'handler' => $stack]), 123, new DateTimeZone('America/Sao_Paulo'));
$manager->register($bot);
function message($bot, $text) {
    $bot->hearMessage(['from' => ['id' => 123], 'chat' => ['type' => 'private'], 'text' => $text])->reply();
}
function callback($bot, $data) {
    $bot->hearUpdateType(SergiX44\Nutgram\Telegram\Properties\UpdateType::CALLBACK_QUERY, [
        'from' => ['id' => 123],
        'message' => ['chat' => ['type' => 'private'], 'date' => 1703892479],
        'data' => $data,
    ])->reply();
}
message($bot, '/todo');
message($bot, 'Teste de criação');
message($bot, 'Descrição');
callback($bot, 'state:todo');
callback($bot, 'period:weekly');
callback($bot, 'preset:work');
callback($bot, 'daysdone');
callback($bot, 'submit');
if (count($history) !== 1) throw new RuntimeException('Criação não chamou a API uma única vez.');
$payload = json_decode((string) $history[0]['request']->getBody(), true);
if ($payload['recurrence_days'] !== [0, 1, 2, 3, 4] || $payload['title'] !== 'Teste de criação') throw new RuntimeException('Payload incorreto.');
echo "Fluxo guiado passou.\n";

$todayHistory = [];
$todayStack = HandlerStack::create(new MockHandler([
    new Response(200, [], '{"todos":[{"id":20,"title":"Tarefa finalizada","state":"done","recurrence":"none"}]}'),
    new Response(200, [], json_encode(['habits' => array_map(fn ($id) => [
        'id' => $id, 'title' => "Hábito {$id}", 'description' => '',
        'status' => $id === 13 ? 'done' : 'pending', 'recurrence' => 'daily',
    ], range(1, 13))])),
]));
$todayStack->push(Middleware::history($todayHistory));
$todayBot = Nutgram::fake();
(new TaskManager(new Client(['base_uri' => 'http://api/', 'handler' => $todayStack]), 123, new DateTimeZone('America/Sao_Paulo')))->register($todayBot);
message($todayBot, '/hoje');
if (count($todayHistory) !== 2 || $todayHistory[1]['request']->getUri()->getPath() !== '/habits/daily') {
    throw new RuntimeException('/hoje deve consultar tarefas e hábitos.');
}
$texts = array_map(fn ($entry) => json_decode((string) $entry['request']->getBody(), true)['text'] ?? '', $todayBot->getRequestHistory());
foreach (range(1, 12) as $id) {
    if (!array_filter($texts, fn ($text) => str_contains($text, "#{$id} Hábito {$id}"))) {
        throw new RuntimeException("Hábito {$id} ausente no /hoje.");
    }
}
$completed = array_values(array_filter($texts, fn ($text) => str_starts_with($text, 'Concluídos — ')));
if (count($completed) !== 1 || !str_contains($completed[0], "• Tarefa #20 Tarefa finalizada\n• Hábito #13 Hábito 13")) {
    throw new RuntimeException('/hoje deve agrupar tarefas e hábitos concluídos em uma mensagem.');
}
foreach ($texts as $text) {
    if ($text !== $completed[0] && (str_contains($text, 'Tarefa finalizada') || str_contains($text, 'Hábito 13'))) {
        throw new RuntimeException('Itens concluídos não devem gerar mensagens individuais.');
    }
}
echo "Agenda de hoje exibe hábitos em aberto e agrupa os itens concluídos.\n";
