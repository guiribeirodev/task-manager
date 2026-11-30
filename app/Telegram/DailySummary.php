<?php

namespace App\Telegram;

use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use JsonException;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Properties\ChatType;
use UnexpectedValueException;

final class DailySummary
{
    public function __construct(
        private readonly ClientInterface $api,
        private readonly int $allowedUserId,
        private readonly DateTimeZone $timezone,
    ) {}

    public function start(Nutgram $bot): void
    {
        if ($this->isAllowed($bot)) {
            $bot->sendMessage('Olá! Envie /hoje para ver suas tarefas e hábitos do dia.');
        }
    }

    public function handle(Nutgram $bot): void
    {
        if (!$this->isAllowed($bot)) {
            return;
        }

        $today = new DateTimeImmutable('now', $this->timezone);
        $filters = ['date' => $today->format('Y-m-d'), 'telegram_id' => $bot->userId()];
        try {
            $todos = $this->items('todos/schedule', 'todos', $filters);
            $habits = $this->items('habits/daily', 'habits', $filters);
        } catch (GuzzleException | JsonException | UnexpectedValueException) {
            $bot->sendMessage('Não consegui consultar a agenda agora. Tente novamente em instantes.');

            return;
        }

        $sections = ['Agenda de '.$today->format('d/m/Y')];
        $sections[] = $this->section('Tarefas', $todos, 'state', [
            'draft' => 'rascunho', 'todo' => 'a fazer', 'doing' => 'em andamento', 'done' => 'concluída',
        ]);
        $sections[] = $this->section('Hábitos', $habits, 'status', [
            'pending' => 'pendente', 'done' => 'feito', 'missed' => 'perdido', 'skipped' => 'ignorado',
        ]);

        $bot->sendChunkedMessage(implode("\n\n", $sections));
    }

    private function isAllowed(Nutgram $bot): bool
    {
        return $bot->chat()?->type === ChatType::PRIVATE && $bot->userId() === $this->allowedUserId;
    }

    private function items(string $path, string $key, array $filters): array
    {
        $response = $this->api->request('GET', $path, ['query' => $filters]);
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $items = $payload[$key] ?? null;
        if (!is_array($items)) {
            throw new UnexpectedValueException("Missing {$key} in API response.");
        }

        return $items;
    }

    private function section(string $name, array $items, string $statusField, array $labels): string
    {
        $lines = [];
        foreach ($items as $item) {
            $status = $item[$statusField];
            $lines[] = '• '.$item['title'].' ('.($labels[$status] ?? $status).')';
        }

        return $name."\n".($lines ? implode("\n", $lines) : 'Nenhum registro para hoje.');
    }
}
