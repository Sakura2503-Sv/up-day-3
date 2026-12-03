<?php

class Task
{
    public $id;
    public $title;
    public $done = false;
    public $priority = "normal";   // Пункт 1 СР: приоритет задачи (normal / high)
    public $createdAt;             // Пункт 4 СР: дата и время создания

    public function __construct($id, $title, $priority = "normal", $createdAt = null)
    {
        $this->id        = $id;
        $this->title     = $title;
        $this->priority  = ($priority === "high") ? "high" : "normal";
        $this->createdAt = $createdAt ?? date("d.m.Y H:i");
    }

    // Переключить статус "выполнено / не выполнено"
    public function toggle()
    {
        $this->done = !$this->done;
    }

    // Упаковка объекта в массив для сохранения в JSON
    public function toArray()
    {
        return [
            "id"        => $this->id,
            "title"     => $this->title,
            "done"      => $this->done,
            "priority"  => $this->priority,
            "createdAt" => $this->createdAt,
        ];
    }

    // Восстановление объекта из массива
    public static function fromArray($a)
    {
        $task = new Task(
            $a["id"],
            $a["title"],
            $a["priority"] ?? "normal",
            $a["createdAt"] ?? date("d.m.Y H:i")
        );
        $task->done = $a["done"] ?? false;
        return $task;
    }
}

class TaskList
{
    private $tasks = [];
    private $file = "tasks.json";

    public function add(Task $t)
    {
        $this->tasks[] = $t;
    }

    public function all()
    {
        return $this->tasks;
    }

    // Генерация уникального ID: максимальный существующий + 1
    public function nextId()
    {
        $max = 0;
        foreach ($this->tasks as $t) {
            if ($t->id > $max) {
                $max = $t->id;
            }
        }
        return $max + 1;
    }

    public function find($id)
    {
        foreach ($this->tasks as $t) {
            if ($t->id === $id) {
                return $t;
            }
        }
        return null;
    }

    public function remove($id)
    {
        $this->tasks = array_values(array_filter(
            $this->tasks,
            fn($t) => $t->id !== $id
        ));
    }

    // Пункт 2 СР: подсчёт количества выполненных задач
    public function countDone()
    {
        $count = 0;
        foreach ($this->tasks as $t) {
            if ($t->done) {
                $count++;
            }
        }
        return $count;
    }

    // Пункт 3 и 4 СР: фильтрация (all|active|done) и сортировка по приоритету и статусу
    public function filter($mode = "all")
    {
        $filtered = array_filter($this->tasks, function ($t) use ($mode) {
            if ($mode === "active") return !$t->done;
            if ($mode === "done")   return $t->done;
            return true;
        });

        // Сортировка:
        // 1) невыполненные (done = false) идут выше выполненных (done = true)
        // 2) важные (priority = "high") идут выше обычных ("normal")
        usort($filtered, function ($a, $b) {
            if ($a->done !== $b->done) {
                return $a->done <=> $b->done;
            }
            $prioA = ($a->priority === "high") ? 1 : 0;
            $prioB = ($b->priority === "high") ? 1 : 0;
            return $prioB <=> $prioA;
        });

        return $filtered;
    }

    public function save()
    {
        $data = [];
        foreach ($this->tasks as $t) {
            $data[] = $t->toArray();
        }
        file_put_contents(
            $this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load()
    {
        if (!file_exists($this->file)) {
            return;
        }
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }
}

// --- Контроллер (обработка действий пользователя) ---
$list = new TaskList();
$list->load();

// 1. Добавление задачи (POST)
if (isset($_POST["title"]) && trim($_POST["title"]) !== "") {
    $priority = $_POST["priority"] ?? "normal";
    $list->add(new Task($list->nextId(), trim($_POST["title"]), $priority));
    $list->save();
    header("Location: index.php");
    exit;
}

// 2. Переключение статуса (GET ?toggle=ID)
if (isset($_GET["toggle"])) {
    $task = $list->find((int)$_GET["toggle"]);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: index.php");
    exit;
}

// 3. Удаление задачи (GET ?delete=ID)
if (isset($_GET["delete"])) {
    $list->remove((int)$_GET["delete"]);
    $list->save();
    header("Location: index.php");
    exit;
}

// Текущий режим фильтрации и расчёт статистики
$currentFilter = $_GET["filter"] ?? "all";
if (!in_array($currentFilter, ["all", "active", "done"], true)) {
    $currentFilter = "all";
}

$visibleTasks = $list->filter($currentFilter);
$totalCount   = count($list->all());
$doneCount    = $list->countDone();
$leftCount    = $totalCount - $doneCount;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мой список задач</title>
    <style>
        body { font-family: Calibri, sans-serif; max-width: 620px; margin: 35px auto; background: #f4f6f8; }
        .card { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        h1 { color: #1b365d; margin-top: 0; margin-bottom: 8px; }
        .stats { background: #e8f0fe; padding: 10px 14px; border-left: 4px solid #1b365d; border-radius: 4px; margin-bottom: 16px; font-size: 15px; }
        form { display: flex; gap: 8px; margin-bottom: 16px; }
        input[type="text"] { flex: 1; padding: 9px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }
        select { padding: 9px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; background: #fff; }
        button { background: #1b365d; color: white; border: none; padding: 9px 16px; border-radius: 4px; cursor: pointer; font-size: 14px; }
        button:hover { background: #2b547e; }
        .filters { margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #e0e4e8; }
        .filters a { color: #1b365d; text-decoration: none; margin-right: 12px; padding: 4px 8px; border-radius: 4px; font-size: 14px; }
        .filters a.active-filter { background: #1b365d; color: white; font-weight: bold; }
        ul { list-style: none; padding: 0; margin: 0; }
        li { display: flex; justify-content: space-between; align-items: center; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 6px; margin-bottom: 8px; background: #fafafa; }
        .task-main { display: flex; flex-direction: column; }
        .done .task-title { text-decoration: line-through; color: gray; }
        .task-date { font-size: 12px; color: #777; margin-top: 3px; }
        .actions a { color: #047857; text-decoration: none; margin-left: 10px; font-weight: bold; font-size: 16px; }
        .actions a.del { color: #dc2626; }
    </style>
</head>
<body>

<div class="card">
    <h1>Мой список задач</h1>

    <!-- Пункт 2 СР: Статистика -->
    <div class="stats">
        Всего задач: <b><?= $totalCount ?></b>,
        выполнено: <b><?= $doneCount ?></b>,
        осталось: <b><?= $leftCount ?></b>
    </div>

    <!-- Форма добавления с выбором приоритета (Пункт 1 СР) -->
    <form method="post">
        <input type="text" name="title" placeholder="Новая задача..." required>
        <select name="priority">
            <option value="normal">Обычный</option>
            <option value="high">🔥 Важный</option>
        </select>
        <button type="submit">Добавить</button>
    </form>

    <!-- Пункт 3 СР: Фильтры -->
    <div class="filters">
        <a href="?filter=all" class="<?= $currentFilter === 'all' ? 'active-filter' : '' ?>">Все</a>
        <a href="?filter=active" class="<?= $currentFilter === 'active' ? 'active-filter' : '' ?>">Активные</a>
        <a href="?filter=done" class="<?= $currentFilter === 'done' ? 'active-filter' : '' ?>">Выполненные</a>
    </div>

    <!-- Список задач -->
    <ul>
        <?php foreach ($visibleTasks as $t): ?>
            <li class="<?= $t->done ? 'done' : '' ?>">
                <div class="task-main">
                    <span class="task-title">
                        <?= $t->priority === 'high' ? '🔥 ' : '' ?><?= htmlspecialchars($t->title) ?>
                    </span>
                    <span class="task-date">Создано: <?= htmlspecialchars($t->createdAt) ?></span>
                </div>
                <div class="actions">
                    <a href="?toggle=<?= $t->id ?>" title="Отметить выполненной">✓</a>
                    <a href="?delete=<?= $t->id ?>" class="del" title="Удалить">✖</a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (count($visibleTasks) === 0): ?>
        <p style="color: #666;">Задач в этом разделе пока нет.</p>
    <?php endif; ?>
</div>

</body>
</html>