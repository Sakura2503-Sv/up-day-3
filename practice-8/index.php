<?php

// Шаг 3: Интерфейс Renderable ("контракт" отрисовки карточки)
interface Renderable
{
    public function render($index = null);
}

// Шаг 1: Абстрактный класс MediaItem
abstract class MediaItem
{
    public $title;
    public $year;
    public $isBorrowed = false; // Пункт 2 СР: статус выдачи

    public function __construct($title, $year, $isBorrowed = false)
    {
        $this->title      = $title;
        $this->year       = (int)$year;
        $this->isBorrowed = (bool)$isBorrowed;
    }

    abstract public function getType();

    // Поиск без учёта регистра (stripos вместо mb_stripos для совместимости без mbstring)
    public function matches($query)
    {
        return $query === "" || stripos($this->title, $query) !== false;
    }

    public function getAge()
    {
        return (int)date("Y") - $this->year;
    }

    // Пункт 2 СР: переключение статуса выдачи
    public function toggleBorrow()
    {
        $this->isBorrowed = !$this->isBorrowed;
    }
}

// Шаг 2: Класс-наследник Book
class Book extends MediaItem implements Renderable
{
    public $author;

    public function __construct($title, $year, $author, $isBorrowed = false)
    {
        parent::__construct($title, $year, $isBorrowed);
        $this->author = $author;
    }

    public function getType()
    {
        return "Книга";
    }

    public function matches($query)
    {
        return parent::matches($query) || stripos($this->author, $query) !== false;
    }

    public function render($index = null)
    {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $cardClass = $this->isBorrowed ? "card-item borrowed" : "card-item";
        $statusBadge = $this->isBorrowed ? " <span class='badge'>(на руках)</span>" : "";
        $btnText = $this->isBorrowed ? "Вернуть" : "Выдать";
        $borrowLink = ($index !== null) ? "<a class='borrow-btn' href='?borrow={$index}'>{$btnText}</a>" : "";

        return "<div class='{$cardClass}'>"
             . "<div class='card-header'><b>{$t}</b>{$statusBadge} {$borrowLink}</div>"
             . "{$this->getType()} • {$a} • {$this->year} г.<br>"
             . "<small>Возраст издания: {$this->getAge()} лет</small>"
             . "</div>";
    }
}

// Шаг 2: Класс-наследник Magazine
class Magazine extends MediaItem implements Renderable
{
    public $number;

    public function __construct($title, $year, $number, $isBorrowed = false)
    {
        parent::__construct($title, $year, $isBorrowed);
        $this->number = (int)$number;
    }

    public function getType()
    {
        return "Журнал";
    }

    public function render($index = null)
    {
        $t = htmlspecialchars($this->title);
        $cardClass = $this->isBorrowed ? "card-item borrowed" : "card-item";
        $statusBadge = $this->isBorrowed ? " <span class='badge'>(на руках)</span>" : "";
        $btnText = $this->isBorrowed ? "Вернуть" : "Выдать";
        $borrowLink = ($index !== null) ? "<a class='borrow-btn' href='?borrow={$index}'>{$btnText}</a>" : "";

        return "<div class='{$cardClass}'>"
             . "<div class='card-header'><b>{$t}</b>{$statusBadge} {$borrowLink}</div>"
             . "{$this->getType()} • №{$this->number} • {$this->year} г."
             . "</div>";
    }
}

// Пункт 1 СР: Новый тип издания Dvd
class Dvd extends MediaItem implements Renderable
{
    public $duration;

    public function __construct($title, $year, $duration, $isBorrowed = false)
    {
        parent::__construct($title, $year, $isBorrowed);
        $this->duration = (int)$duration;
    }

    public function getType()
    {
        return "DVD";
    }

    public function render($index = null)
    {
        $t = htmlspecialchars($this->title);
        $cardClass = $this->isBorrowed ? "card-item borrowed" : "card-item";
        $statusBadge = $this->isBorrowed ? " <span class='badge'>(на руках)</span>" : "";
        $btnText = $this->isBorrowed ? "Вернуть" : "Выдать";
        $borrowLink = ($index !== null) ? "<a class='borrow-btn' href='?borrow={$index}'>{$btnText}</a>" : "";

        return "<div class='{$cardClass}'>"
             . "<div class='card-header'><b>🎬 {$t}</b>{$statusBadge} {$borrowLink}</div>"
             . "{$this->getType()} • Длительность: {$this->duration} мин. • {$this->year} г."
             . "</div>";
    }
}

// Шаг 4: Класс-коллекция Library
class Library
{
    private $items = [];
    private $file = "library.json";

    public function add(MediaItem $item)
    {
        $this->items[] = $item;
    }

    // Пункт 2 СР: доступ к изданию по индексу для выдачи/возврата
    public function getByIndex($i)
    {
        return $this->items[$i] ?? null;
    }

    // Поиск с сохранением исходных индексов массива для корректной работы ?borrow=N
    public function search($query)
    {
        $result = [];
        foreach ($this->items as $index => $item) {
            if ($item->matches(trim($query))) {
                $result[$index] = $item;
            }
        }
        return $result;
    }

    public function count()
    {
        return count($this->items);
    }

    // Пункт 3 СР: подсчёт статистики по типам через instanceof
    public function stats()
    {
        $res = ["books" => 0, "magazines" => 0, "dvds" => 0];
        foreach ($this->items as $item) {
            if ($item instanceof Book) {
                $res["books"]++;
            } elseif ($item instanceof Magazine) {
                $res["magazines"]++;
            } elseif ($item instanceof Dvd) {
                $res["dvds"]++;
            }
        }
        return $res;
    }

    // Пункт 3 СР: сортировка по году издания с сохранением ключей (uasort)
    public function sortByYear(&$itemsArray)
    {
        uasort($itemsArray, fn($a, $b) => $a->year <=> $b->year);
    }

    public function save()
    {
        $data = [];
        foreach ($this->items as $item) {
            $data[] = $this->itemToArray($item);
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
            $borrowed = $a["isBorrowed"] ?? false;
            if ($a["type"] === "book") {
                $this->items[] = new Book($a["title"], $a["year"], $a["author"], $borrowed);
            } elseif ($a["type"] === "magazine") {
                $this->items[] = new Magazine($a["title"], $a["year"], $a["number"], $borrowed);
            } elseif ($a["type"] === "dvd") {
                $this->items[] = new Dvd($a["title"], $a["year"], $a["duration"], $borrowed);
            }
        }
    }

    private function itemToArray(MediaItem $item)
    {
        if ($item instanceof Book) {
            return [
                "type"       => "book",
                "title"      => $item->title,
                "year"       => $item->year,
                "author"     => $item->author,
                "isBorrowed" => $item->isBorrowed
            ];
        }
        if ($item instanceof Dvd) {
            return [
                "type"       => "dvd",
                "title"      => $item->title,
                "year"       => $item->year,
                "duration"   => $item->duration,
                "isBorrowed" => $item->isBorrowed
            ];
        }
        return [
            "type"       => "magazine",
            "title"      => $item->title,
            "year"       => $item->year,
            "number"     => $item->number,
            "isBorrowed" => $item->isBorrowed
        ];
    }
}

// Шаг 5: Обработка действий пользователя
$lib = new Library();
$lib->load();

// 1. Добавление нового издания (POST)
if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) {
    $title = trim($_POST["title"]);
    $year  = (int)$_POST["year"];

    if ($title !== "" && $year > 1400 && $year <= (int)date("Y")) {
        if ($_POST["kind"] === "book") {
            $lib->add(new Book($title, $year, trim($_POST["author"] ?? "")));
        } elseif ($_POST["kind"] === "dvd") {
            $lib->add(new Dvd($title, $year, (int)($_POST["duration"] ?? 0)));
        } else {
            $lib->add(new Magazine($title, $year, (int)($_POST["number"] ?? 0)));
        }
        $lib->save();
        header("Location: index.php");
        exit;
    }
}

// 2. Выдача / возврат издания (GET ?borrow=N)
if (isset($_GET["borrow"])) {
    $item = $lib->getByIndex((int)$_GET["borrow"]);
    if ($item) {
        $item->toggleBorrow();
        $lib->save();
    }
    header("Location: index.php");
    exit;
}

// 3. Поиск и сортировка
$query = $_GET["q"] ?? "";
$sort  = $_GET["sort"] ?? "";
$found = $lib->search($query);

if ($sort === "year") {
    $lib->sortByYear($found);
}

$stats = $lib->stats();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Электронная библиотека</title>
    <style>
        body { font-family: Calibri, sans-serif; max-width: 720px; margin: 30px auto; background: #f4f6f8; }
        .container { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        h1 { color: #1b365d; margin-top: 0; margin-bottom: 10px; }
        .stats-bar { background: #e8f0fe; padding: 10px 14px; border-left: 4px solid #1b365d; border-radius: 4px; margin-bottom: 15px; font-size: 15px; }
        form { margin: 14px 0; padding: 14px; background: #eef2fb; border-radius: 8px; }
        .form-row { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
        input[type="text"], input[type="number"], select { padding: 8px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }
        input[type="text"] { flex: 1; min-width: 140px; }
        input[type="number"] { width: 110px; }
        button { background: #1b365d; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; font-size: 14px; }
        button:hover { background: #2b547e; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; margin: 14px 0; }
        .sort-links a { color: #1b365d; text-decoration: none; margin-left: 10px; font-weight: bold; }
        .card-item { border: 1px solid #d1d5db; border-radius: 8px; padding: 12px 15px; margin: 10px 0; background: #fff; line-height: 1.5; }
        .card-item.borrowed { background: #e5e7eb; border-color: #9ca3af; color: #4b5563; }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; }
        .badge { background: #6b7280; color: white; font-size: 12px; padding: 2px 7px; border-radius: 4px; margin-left: 6px; }
        .borrow-btn { font-size: 13px; color: #047857; text-decoration: none; font-weight: bold; border: 1px solid #047857; padding: 2px 8px; border-radius: 4px; }
        .borrow-btn:hover { background: #047857; color: white; }
    </style>
</head>
<body>

<div class="container">
    <h1>Электронная библиотека</h1>

    <!-- Пункт 3 СР: Статистика по типам изданий -->
    <div class="stats-bar">
        Всего в фонде: <b><?= $lib->count() ?></b> |
        Книг: <b><?= $stats["books"] ?></b> |
        Журналов: <b><?= $stats["magazines"] ?></b> |
        DVD: <b><?= $stats["dvds"] ?></b>
    </div>

    <!-- Форма поиска -->
    <form method="get">
        <div class="form-row" style="margin-top:0;">
            <input type="text" name="q" placeholder="Поиск по названию или автору..." value="<?= htmlspecialchars($query) ?>">
            <button type="submit">Найти</button>
            <?php if ($query !== "" || $sort !== ""): ?>
                <a href="index.php" style="align-self:center; color:#555; text-decoration:none; margin-left:6px;">Сбросить</a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Форма добавления издания -->
    <form method="post">
        <b>Добавить новое издание:</b>
        <div class="form-row">
            <select name="kind">
                <option value="book">Книга</option>
                <option value="magazine">Журнал</option>
                <option value="dvd">DVD-диск</option>
            </select>
            <input type="text" name="title" placeholder="Название" required>
            <input type="number" name="year" placeholder="Год" required>
            <input type="text" name="author" placeholder="Автор (для книги)">
            <input type="number" name="number" placeholder="№ (для журнала)">
            <input type="number" name="duration" placeholder="Мин. (для DVD)">
            <button type="submit">Добавить</button>
        </div>
    </form>

    <!-- Панель результатов и сортировки -->
    <div class="toolbar">
        <div>Найдено изданий: <b><?= count($found) ?></b></div>
        <div class="sort-links">
            Сортировка:
            <a href="?q=<?= urlencode($query) ?>&sort=year">По году издания ↑</a>
            <a href="?q=<?= urlencode($query) ?>">По умолчанию</a>
        </div>
    </div>

    <!-- Вывод карточек -->
    <?php foreach ($found as $index => $item): ?>
        <?= $item->render($index) ?>
    <?php endforeach; ?>

    <?php if (count($found) === 0): ?>
        <p style="color:#666;">Изданий по вашему запросу не найдено.</p>
    <?php endif; ?>
</div>

</body>
</html>