<?php

namespace App\Telegram;

use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ClientException;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Properties\ChatType;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton as Button;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup as Keyboard;

final class TaskManager
{
    private array $drafts = [];

    public function __construct(private ClientInterface $api, private int $userId, private DateTimeZone $timezone) {}

    public function register(Nutgram $bot): void
    {
        $bot->onMessage(fn (Nutgram $bot) => $this->dispatch($bot));
        $bot->onCallbackQuery(fn (Nutgram $bot) => $this->dispatch($bot));
    }

    private function request(string $method, string $path, array $data = []): array
    {
        $options = $method === 'GET' ? ['query' => $data] : ['json' => $data];
        return json_decode((string) $this->api->request($method, $path, $options)->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function send(Nutgram $bot, string $text, array $buttons = []): void
    {
        $keyboard = Keyboard::make();
        foreach ($buttons as $row) {
            $keyboard->addRow(...array_map(fn ($item) => Button::make($item[0], callback_data: $item[1]), $row));
        }
        $bot->sendChunkedMessage($text, reply_markup: $buttons ? $keyboard : null);
    }

    private function today(): string
    {
        return (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
    }

    private function date(string $input): string
    {
        $input = trim(mb_strtolower($input));
        $today = new DateTimeImmutable($this->today(), $this->timezone);
        if (in_array($input, ['', 'hoje'], true)) return $today->format('Y-m-d');
        if (in_array($input, ['amanha', 'amanhã'], true)) return $today->modify('+1 day')->format('Y-m-d');
        foreach (['!d/m/Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $input, $this->timezone);
            if ($date && $date->format(substr($format, 1)) === $input) return $date->format('Y-m-d');
        }
        throw new \InvalidArgumentException('Informe uma data válida no formato DD/MM/AAAA ou AAAA-MM-DD.');
    }

    private function own(string $kind, int $id): array
    {
        if ($kind === 'habits') {
            $item = $this->request('GET', "habits/{$id}");
            if ($item['user_id'] === $this->userId) return $item;
        } else {
            $offset = 0;
            do {
                $items = $this->request('GET', 'todos/', ['telegram_id' => $this->userId, 'offset' => $offset, 'limit' => 100])['todos'];
                foreach ($items as $item) if ($item['id'] === $id) return $item;
                $offset += 100;
            } while (count($items) === 100);
        }
        throw new \InvalidArgumentException('Registro não encontrado para seu usuário.');
    }

    public function dispatch(Nutgram $bot): void
    {
        if ($bot->chat()?->type !== ChatType::PRIVATE || $bot->userId() !== $this->userId) return;
        $callback = $bot->callbackQuery();
        try {
            if ($callback) {
                $bot->answerCallbackQuery();
                $this->callback($bot, $callback->data ?? '');
                return;
            }
            $text = trim($bot->message()?->text ?? '');
            if ($text === '') return;
            if (!str_starts_with($text, '/')) {
                $this->text($bot, $text);
                return;
            }
            [$command, $args] = array_pad(preg_split('/\s+/', $text, 2), 2, '');
            $command = explode('@', $command)[0];
            switch ($command) {
                case '/start':
                    try {
                        $this->request('GET', "users/{$this->userId}");
                    } catch (ClientException $error) {
                        if ($error->getResponse()->getStatusCode() !== 404) throw $error;
                        $this->request('POST', 'users/', ['id' => $this->userId, 'username' => 'telegram_'.$this->userId, 'email' => $this->userId.'@telegram.local', 'password' => bin2hex(random_bytes(24))]);
                    }
                    $this->help($bot);
                    break;
                case '/help': $this->help($bot); break;
                case '/cancel': unset($this->drafts[$this->userId]); $this->send($bot, 'Operação cancelada.'); break;
                case '/todo': case '/addtodo': case '/criar': $this->begin($bot, 'todos'); break;
                case '/novohabito': case '/addhabit': case '/criar_habito': $this->begin($bot, 'habits'); break;
                case '/hoje':
                    $this->view($bot, 'todos', $this->today(), 'habits');
                    break;
                case '/agenda': case '/schedule': case '/amanha': case '/amanhã': case '/data': case '/list': case '/todos':
                    $this->view($bot, 'todos', $this->date(in_array($command, ['/amanha', '/amanhã']) ? 'amanhã' : $args)); break;
                case '/habitos': case '/habits': case '/habito': $this->view($bot, 'habits', $this->date($args)); break;
                case '/meushabitos': case '/todoshabitos': $this->allHabits($bot); break;
                case '/habito_stats': $this->detail($bot, (int) $args); break;
                case '/habito_checkin':
                    [$id, $status, $notes] = array_pad(preg_split('/\s+/', $args, 3), 3, '');
                    $this->own('habits', (int) $id);
                    if (!in_array($status ?: 'done', ['done', 'pending', 'missed', 'skipped'], true)) throw new \InvalidArgumentException('Use done, pending, missed ou skipped.');
                    $this->request('POST', "habits/{$id}/checkin", ['status' => $status ?: 'done', 'notes' => $notes ?: null, 'date' => $this->today()]);
                    $this->send($bot, 'Check-in registrado.'); break;
                case '/todo_delete': case '/habito_delete':
                    $kind = $command === '/todo_delete' ? 'todos' : 'habits';
                    $this->own($kind, (int) $args);
                    $this->request('DELETE', "{$kind}/".(int) $args);
                    $this->send($bot, 'Registro excluído.'); break;
                case '/todo_edit':
                    $parts = array_map('trim', explode('|', $args));
                    if (count($parts) !== 4 || !ctype_digit($parts[0])) throw new \InvalidArgumentException('Use /todo_edit ID | título ou null | descrição ou null | estado ou null');
                    $this->own('todos', (int) $parts[0]);
                    $payload = [];
                    foreach (['title', 'description', 'state'] as $index => $field) if (strtolower($parts[$index + 1]) !== 'null') $payload[$field] = $parts[$index + 1];
                    if (!$payload) throw new \InvalidArgumentException('Informe ao menos um campo.');
                    $this->request('PATCH', 'todos/'.$parts[0], $payload);
                    $this->send($bot, 'Tarefa atualizada.'); break;
                case '/users': $this->send($bot, json_encode($this->request('GET', 'users/', ['limit' => 100]), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); break;
                default: $this->help($bot);
            }
        } catch (\InvalidArgumentException $error) {
            $this->send($bot, $error->getMessage());
        } catch (\Throwable $error) {
            error_log('Telegram handler failed: '.get_class($error));
            $this->send($bot, 'Não consegui concluir a operação. Tente novamente.');
        }
    }

    private function help(Nutgram $bot): void
    {
        $this->send($bot, "/agenda [data], /hoje, /amanha, /list, /todos\n/todo, /addtodo, /criar — criação guiada\n/todo_edit ID | título | descrição | estado (null mantém o campo)\n/todo_delete ID\n/habitos [data], /meushabitos\n/novohabito, /addhabit\n/habito_stats ID\n/habito_checkin ID [done|pending|missed|skipped] [notas]\n/habito_delete ID\n/users, /cancel, /help", [[['Agenda', 'view:todos:'.$this->today()], ['Hábitos', 'view:habits:'.$this->today()]], [['Nova tarefa', 'new:todos'], ['Novo hábito', 'new:habits']]]);
    }

    private function view(Nutgram $bot, string $kind, string $date, string ...$additionalKinds): void
    {
        $completed = [];
        foreach ([$kind, ...$additionalKinds] as $listKind) {
            $completed = array_merge($completed, $this->sendDailyItems($bot, $listKind, $date));
        }

        if ($completed) {
            $this->send($bot, "Concluídos — {$date}\n".implode("\n", $completed));
        }
    }

    private function sendDailyItems(Nutgram $bot, string $kind, string $date): array
    {
        $endpoint = $kind === 'todos' ? 'todos/schedule' : 'habits/daily';
        $items = $this->request('GET', $endpoint, ['date' => $date, 'telegram_id' => $this->userId])[$kind];
        $this->send($bot, ($kind === 'todos' ? 'Tarefas' : 'Hábitos').' — '.$date);
        $completed = [];
        foreach ($items as $item) {
            $status = $item['state'] ?? $item['status'];
            if ($status === 'done') {
                $label = $kind === 'todos' ? 'Tarefa' : 'Hábito';
                $completed[] = "• {$label} #{$item['id']} {$item['title']}";
                continue;
            }

            $text = "#{$item['id']} {$item['title']}\n".($item['description'] ?? '')."\n{$status} · {$item['recurrence']}";
            if ($item['is_recurring_occurrence'] ?? false) $text .= ' · ocorrência recorrente';
            $action = $kind === 'todos' ? 'task' : 'check';
            $this->send($bot, $text, [[['Concluir', "{$action}:{$item['id']}:{$date}"]], ...($kind === 'habits' ? [[['Detalhes', "detail:{$item['id']}"]]] : [])]);
        }
        if (count($items) === count($completed)) $this->send($bot, 'Nenhum item em aberto para esta data.');
        $base = new DateTimeImmutable($date);
        $this->send($bot, 'Navegar', [
            [['◀ Dia anterior', "view:{$kind}:".$base->modify('-1 day')->format('Y-m-d')], ['Hoje', "view:{$kind}:".$this->today()], ['Próximo dia ▶', "view:{$kind}:".$base->modify('+1 day')->format('Y-m-d')]],
            [['Escolher data', "picker:{$kind}:{$date}"], ['Criar', "new:{$kind}"]],
        ]);

        return $completed;
    }

    private function allHabits(Nutgram $bot): void
    {
        $offset = 0;
        do {
            $items = $this->request('GET', 'habits/', ['telegram_id' => $this->userId, 'offset' => $offset, 'limit' => 100])['habits'];
            foreach ($items as $item) $this->send($bot, "#{$item['id']} {$item['title']} · ".($item['is_active'] ? 'ativo' : 'pausado'), [[['Detalhes', "detail:{$item['id']}"]]]);
            $offset += 100;
        } while (count($items) === 100);
        if ($offset === 100 && !$items) $this->send($bot, 'Você ainda não tem hábitos.');
    }

    private function detail(Nutgram $bot, int $id): void
    {
        $habit = $this->own('habits', $id);
        $stats = $this->request('GET', "habits/{$id}/stats");
        $logs = $this->request('GET', "habits/{$id}/logs")['logs'];
        $text = "#{$id} {$habit['title']}\n{$habit['description']}\nRecorrência: {$habit['recurrence']}\nSequência atual: {$stats['current_streak']}\nMaior sequência: {$stats['longest_streak']}\nConclusão: {$stats['completion_rate']}%\nFeitos: {$stats['completed_days']} · Perdidos: {$stats['missed_days']} · Pulados: {$stats['skipped_days']}\nHistórico recente";
        foreach (array_slice($logs, 0, 10) as $log) $text .= "\n{$log['date']} · {$log['status']} ".($log['notes'] ?? '');
        $this->send($bot, $text, [
            [['Feito', "status:{$id}:done"], ['Não realizado', "status:{$id}:missed"], ['Pular', "status:{$id}:skipped"]],
            [[$habit['is_active'] ? 'Pausar' : 'Ativar', "active:{$id}"], ['Excluir', "delete:{$id}"]],
            [['Todos os hábitos', 'all']],
        ]);
    }

    private function begin(Nutgram $bot, string $kind): void
    {
        $this->drafts[$this->userId] = ['step' => 'title', 'kind' => $kind, 'data' => ['user_id' => $this->userId, 'description' => '', 'state' => 'todo']];
        $this->send($bot, 'Qual é o título? Use /cancel para cancelar.');
    }

    private function text(Nutgram $bot, string $text): void
    {
        $draft = &$this->drafts[$this->userId];
        if (!$draft) {
            unset($this->drafts[$this->userId]);
            $reply = $this->request('POST', 'messages', ['user_id' => $this->userId, 'text' => $text]);
            $this->send($bot, $reply['reply']);
            return;
        }
        switch ($draft['step']) {
            case 'date':
                $date = $this->date($text);
                $kind = $draft['kind'];
                unset($this->drafts[$this->userId]);
                $this->view($bot, $kind, $date); break;
            case 'title':
                $draft['data']['title'] = $text;
                $draft['step'] = 'description';
                $this->send($bot, 'Envie a descrição ou pule.', [[['Pular descrição', 'skip']]]); break;
            case 'description':
                $draft['data']['description'] = $text;
                $this->afterDescription($bot); break;
            case 'days':
                $days = preg_split('/[ ,;]+/', $text);
                foreach ($days as $day) if (!ctype_digit($day)) throw new \InvalidArgumentException('Informe os dias separados por vírgula.');
                $draft['data']['recurrence_days'] = array_values(array_unique(array_map('intval', $days)));
                $this->confirmDays($bot); break;
            default: $this->send($bot, 'Use os botões para continuar ou /cancel.');
        }
    }

    private function afterDescription(Nutgram $bot): void
    {
        $draft = &$this->drafts[$this->userId];
        if ($draft['kind'] === 'todos') {
            $draft['step'] = 'state';
            $this->send($bot, 'Estado inicial', [[['A fazer', 'state:todo'], ['Em andamento', 'state:doing'], ['Rascunho', 'state:draft']]]);
        } else $this->period($bot);
    }

    private function period(Nutgram $bot): void
    {
        $this->drafts[$this->userId]['step'] = 'period';
        $this->send($bot, 'Selecione a recorrência', [[['Nenhuma', 'period:none'], ['Diária', 'period:daily']], [['Semanal', 'period:weekly'], ['Mensal', 'period:monthly']]]);
    }

    private function days(Nutgram $bot): void
    {
        $draft = &$this->drafts[$this->userId];
        $draft['step'] = 'days';
        $weekly = $draft['data']['recurrence'] === 'weekly';
        $buttons = [];
        $row = [];
        foreach ($weekly ? range(0, 6) : range(1, 31) as $day) {
            $label = $weekly ? ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'][$day] : (string) $day;
            $row[] = [(in_array($day, $draft['data']['recurrence_days'], true) ? '✅ ' : '⬜ ').$label, "day:{$day}"];
            if (count($row) === 7) { $buttons[] = $row; $row = []; }
        }
        if ($row) $buttons[] = $row;
        if ($weekly) $buttons[] = [['Dias úteis', 'preset:work'], ['Fim de semana', 'preset:weekend']];
        $buttons[] = [['Todos', 'preset:all'], ['Limpar', 'preset:clear'], ['Confirmar dias', 'daysdone']];
        $this->send($bot, 'Selecione os dias ou digite os números separados por vírgula. Semana: 0=segunda, 6=domingo.', $buttons);
    }

    private function confirmDays(Nutgram $bot): void
    {
        $draft = &$this->drafts[$this->userId];
        $days = $draft['data']['recurrence_days'];
        $weekly = $draft['data']['recurrence'] === 'weekly';
        if (!$days || min($days) < ($weekly ? 0 : 1) || max($days) > ($weekly ? 6 : 31)) throw new \InvalidArgumentException('Selecione dias válidos para a recorrência.');
        $this->confirmation($bot);
    }

    private function confirmation(Nutgram $bot): void
    {
        $draft = &$this->drafts[$this->userId];
        $draft['step'] = 'confirm';
        $data = $draft['data'];
        $this->send($bot, "Confirmar criação?\n{$data['title']}\n{$data['description']}\n{$data['state']} · {$data['recurrence']}\nDias: ".implode(', ', $data['recurrence_days'] ?? []), [[['Confirmar', 'submit'], ['Cancelar', 'cancel']]]);
    }

    private function callback(Nutgram $bot, string $value): void
    {
        $parts = explode(':', $value);
        $action = $parts[0];
        $id = (int) ($parts[1] ?? 0);
        switch ($action) {
            case 'cancel': unset($this->drafts[$this->userId]); $this->send($bot, 'Operação cancelada.'); return;
            case 'new': $this->begin($bot, $parts[1]); return;
            case 'all': $this->allHabits($bot); return;
            case 'view': $this->view($bot, $parts[1], $this->date($parts[2])); return;
            case 'detail': $this->detail($bot, $id); return;
            case 'picker':
                $rows = [];
                $base = new DateTimeImmutable($parts[2]);
                for ($day = 0; $day < 7; ++$day) {
                    $date = $base->modify("+{$day} day")->format('Y-m-d');
                    $rows[] = [[$date, "view:{$parts[1]}:{$date}"]];
                }
                $rows[] = [['Digitar data', 'input:'.$parts[1]]];
                $this->send($bot, 'Escolha a data', $rows); return;
            case 'input':
                $this->drafts[$this->userId] = ['kind' => $parts[1], 'step' => 'date'];
                $this->send($bot, 'Digite a data no formato DD/MM/AAAA.'); return;
            case 'task':
                $item = $this->own('todos', $id);
                $this->request('PATCH', "todos/{$id}", ['state' => $item['state'] === 'done' ? 'todo' : 'done']);
                $this->view($bot, 'todos', $parts[2]); return;
            case 'check':
                $this->own('habits', $id);
                $date = $this->date($parts[2]);
                $logs = $this->request('GET', "habits/{$id}/logs", ['from_date' => $date, 'to_date' => $date])['logs'];
                $status = ($logs[0]['status'] ?? 'pending') === 'done' ? 'pending' : 'done';
                $this->request('POST', "habits/{$id}/checkin", ['date' => $date, 'status' => $status]);
                $this->view($bot, 'habits', $date); return;
            case 'status':
                $this->own('habits', $id);
                $this->request('POST', "habits/{$id}/checkin", ['date' => $this->today(), 'status' => $parts[2]]);
                $this->detail($bot, $id); return;
            case 'active':
                $habit = $this->own('habits', $id);
                $this->request('PATCH', "habits/{$id}", ['is_active' => !$habit['is_active']]);
                $this->detail($bot, $id); return;
            case 'delete':
                $this->own('habits', $id);
                $this->send($bot, 'Confirmar exclusão do hábito?', [[['Excluir', "deleteconfirmed:{$id}"], ['Voltar', "detail:{$id}"]]]); return;
            case 'deleteconfirmed':
                $this->own('habits', $id);
                $this->request('DELETE', "habits/{$id}");
                $this->send($bot, 'Hábito excluído.'); return;
        }
        $draft = &$this->drafts[$this->userId];
        if (!$draft) { unset($this->drafts[$this->userId]); $this->send($bot, 'Esta operação expirou. Inicie novamente com /todo ou /novohabito.'); return; }
        switch ($action) {
            case 'skip':
                if ($draft['step'] !== 'description') return;
                $this->afterDescription($bot); break;
            case 'state':
                if ($draft['step'] !== 'state' || !in_array($parts[1], ['todo', 'doing', 'draft'], true)) return;
                $draft['data']['state'] = $parts[1]; $this->period($bot); break;
            case 'period':
                if ($draft['step'] !== 'period' || !in_array($parts[1], ['none', 'daily', 'weekly', 'monthly'], true)) return;
                $draft['data']['recurrence'] = $parts[1];
                $draft['data']['recurrence_days'] = [];
                if (in_array($parts[1], ['weekly', 'monthly'], true)) $this->days($bot); else $this->confirmation($bot);
                break;
            case 'day':
                if ($draft['step'] !== 'days') return;
                $days = $draft['data']['recurrence_days'];
                $draft['data']['recurrence_days'] = in_array($id, $days, true) ? array_values(array_diff($days, [$id])) : [...$days, $id];
                $this->days($bot); break;
            case 'preset':
                if ($draft['step'] !== 'days') return;
                $draft['data']['recurrence_days'] = match ($parts[1]) { 'work' => range(0, 4), 'weekend' => [5, 6], 'all' => $draft['data']['recurrence'] === 'weekly' ? range(0, 6) : range(1, 31), default => [] };
                $this->days($bot); break;
            case 'daysdone':
                if ($draft['step'] === 'days') $this->confirmDays($bot); break;
            case 'submit':
                if ($draft['step'] !== 'confirm') return;
                $payload = $draft['data'];
                if ($draft['kind'] === 'habits') unset($payload['state']);
                else $payload['due_date'] = $this->today().'T00:00:00';
                $created = $this->request('POST', $draft['kind'].'/', $payload);
                unset($this->drafts[$this->userId]);
                $this->send($bot, "Criado com sucesso. ID: {$created['id']}"); break;
        }
    }
}
