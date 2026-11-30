<?php

use App\Models\HabitLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
set_exception_handler(function (Throwable $exception) {
    fwrite(STDERR, $exception."\n");
    exit(1);
});
$app['config']->set('database.default', 'sqlite');
$app['config']->set('database.connections.sqlite.database', ':memory:');
$app['config']->set('task_manager.bot_key', 'testing-key');
$app['config']->set('app.debug', true);
$console = $app->make(Illuminate\Contracts\Console\Kernel::class);
if ($console->call('migrate', ['--force' => true]) !== 0) {
    fwrite(STDERR, $console->output());
    exit(1);
}
CarbonImmutable::setTestNow('2026-11-28 10:00:00');
Illuminate\Support\Carbon::setTestNow('2026-11-28 10:00:00');

function expect(mixed $actual, mixed $expected): void
{
    if ($actual !== $expected) {
        throw new RuntimeException('Expected '.var_export($expected, true).', got '.var_export($actual, true));
    }
}

function api(string $method, string $path, int $status, ?array $body = null, ?string $key = 'testing-key'): array|string
{
    global $kernel;

    $headers = ['HTTP_ACCEPT' => 'application/json'];
    if ($body !== null) {
        $headers['CONTENT_TYPE'] = 'application/json';
    }
    if ($key !== null) {
        $headers['HTTP_X_BOT_API_KEY'] = $key;
    }

    $request = Request::create($path, $method, server: $headers, content: $body === null ? null : json_encode($body));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if ($response->getStatusCode() !== $status) {
        throw new RuntimeException("{$method} {$path}: Expected {$status}, got {$response->getStatusCode()} ".$response->getContent());
    }

    $content = $response instanceof Symfony\Component\HttpFoundation\BinaryFileResponse
        ? file_get_contents($response->getFile()->getPathname())
        : $response->getContent();

    return str_contains($response->headers->get('Content-Type', ''), 'application/json')
        ? json_decode($content, true, flags: JSON_THROW_ON_ERROR)
        : $content;
}

expect(isset(api('GET', '/openapi.json', 200)['paths']['/habits/{habit_id}/checkin']), true);
expect(str_contains(api('GET', '/docs', 200), 'SwaggerUIBundle'), true);
expect(str_contains(api('GET', '/redoc', 200), 'spec-url="/openapi.json"'), true);
expect(api('GET', '/', 200), ['message' => 'Olá Mundo!']);
expect(str_contains(api('GET', '/exercicio-html', 200), '<h1> Olá Mundo </h1>'), true);
expect(api('POST', '/messages', 200, ['user_id' => 1, 'text' => ' teste ']), ['reply' => 'Recebi:  teste ']);
expect(api('POST', '/messages', 200, ['user_id' => 1, 'text' => '']), ['reply' => 'Recebi: ']);
api('GET', '/todos/', 401, key: null);
api('GET', '/habits/', 401, key: 'wrong-key');

$user = ['id' => 12345678901, 'username' => 'telegram', 'email' => 'telegram@example.com', 'password' => 'secret'];
$publicUser = $user;
unset($publicUser['password']);
expect(api('POST', '/users/', 201, $user), $publicUser);
expect(api('GET', '/users/'.$user['id'], 200), $publicUser);
expect(password_verify('secret', User::find($user['id'])->password), true);
expect(api('GET', '/users/?limit=1', 200), ['users' => [$publicUser]]);
expect(api('POST', '/users/', 409, $user), ['detail' => 'User already exists']);
$withoutId = ['username' => 'outro', 'email' => 'outro@example.com', 'password' => 'other'];
api('POST', '/users/', 201, $withoutId);
expect(api('POST', '/users/', 409, $withoutId), ['detail' => 'Username already exists']);
api('GET', '/users/invalid', 422);
api('GET', '/users/999', 404);

$todoInput = [
    'title' => 'Revisar tarefas', 'description' => '', 'state' => 'todo',
    'user_id' => $user['id'], 'recurrence' => 'weekly', 'recurrence_days' => [0, 2],
    'due_date' => '2026-11-30T09:00:00',
];
api('POST', '/todos/', 422, array_replace($todoInput, ['recurrence_days' => [7]]));
$todo = api('POST', '/todos/', 200, $todoInput);
$id = $todo['id'];
expect($todo['description'], '');
expect($todo['due_date'], '2026-11-30T09:00:00');
expect(api('GET', '/todos/?title=Revisar&telegram_id='.$user['id'], 200)['todos'][0]['id'], $id);
expect(api('GET', '/todos/schedule?date=2026-11-30', 200)['todos'][0]['is_recurring_occurrence'], false);
expect(api('GET', '/todos/schedule?date=2026-12-02', 200)['todos'][0]['is_recurring_occurrence'], true);
expect(api('GET', '/todos/schedule?date=2026-12-01', 200)['todos'], []);
expect(api('PATCH', "/todos/{$id}", 200, ['state' => 'done'])['state'], 'done');
api('PATCH', "/todos/{$id}", 200, ['state' => 'done']);
$next = api('GET', '/todos/?state=todo', 200)['todos'];
expect(count($next), 1);
expect($next[0]['due_date'], '2026-12-02T09:00:00');
api('DELETE', "/todos/{$id}", 200);
api('DELETE', "/todos/{$id}", 404);
$monthly = api('POST', '/todos', 200, array_replace($todoInput, [
    'recurrence' => 'monthly', 'recurrence_days' => [31], 'due_date' => '2027-01-31T09:00:00',
]));
$items = api('GET', '/todos/schedule?date=2027-02-28', 200)['todos'];
expect($items[0]['id'], $monthly['id']);
expect($items[0]['due_date'], '2027-02-28T09:00:00');
api('PATCH', '/todos/'.$monthly['id'], 200, ['due_date' => null]);

$habit = api('POST', '/habits/', 201, ['title' => 'Ler', 'user_id' => $user['id']]);
$id = $habit['id'];
expect($habit['recurrence'], 'daily');
expect($habit['description'], '');
expect(api('GET', '/habits/daily?date=2026-11-28', 200)['habits'][0]['status'], 'pending');
$log = api('POST', "/habits/{$id}/checkin", 201, ['notes' => '15 minutos']);
expect($log['date'], '2026-11-28');
expect($log['status'], 'done');
$updatedLog = api('POST', "/habits/{$id}/checkin", 201, ['status' => 'skipped']);
expect($updatedLog['id'], $log['id']);
expect($updatedLog['notes'], '15 minutos');
expect(api('GET', '/habits/daily', 200)['habits'][0]['status'], 'skipped');
expect(api('GET', "/habits/{$id}/logs?status=skipped&from_date=2026-11-28", 200)['logs'], [$updatedLog]);
$stats = api('GET', "/habits/{$id}/stats", 200);
expect($stats['total_scheduled_days'], 1);
expect($stats['skipped_days'], 1);
expect(api('PATCH', "/habits/{$id}", 200, ['is_active' => false])['is_active'], false);
expect(count(api('GET', '/habits/?is_active=false', 200)['habits']), 1);
expect(api('GET', '/habits/daily', 200)['habits'], []);
api('DELETE', "/habits/{$id}", 200);
expect(HabitLog::count(), 0);
api('GET', "/habits/{$id}/logs", 404);

echo "Testes de integração passaram.\n";
