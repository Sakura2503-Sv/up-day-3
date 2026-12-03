<?php

// Шаг 1: Трейт для даты создания
trait Timestampable {
    public $createdAt;

    public function initTimestamp() {
        if (!$this->createdAt) {
            $this->createdAt = date("d.m.Y H:i");
        }
    }
}

// Шаг 1: Интерфейс Renderable
interface Renderable {
    public function render($isSinglePost = false);
}

// Шаг 2: Класс User и Admin (наследование)
class User {
    public $name;

    public function __construct($name) {
        $cleanName = trim($name);
        $this->name = $cleanName !== "" ? $cleanName : "Гость";
    }

    public function getRole() { return "Автор"; }
    public function canDelete() { return false; }
}

class Admin extends User {
    public function getRole() { return "Администратор"; }
    public function canDelete() { return true; }
}

// Шаг 3: Класс Comment (композиция, трейт, интерфейс)
class Comment implements Renderable {
    use Timestampable;

    public $author;
    public $text;

    public function __construct($author, $text) {
        $this->author = trim($author) !== "" ? trim($author) : "Гость";
        $this->text   = $text;
        $this->initTimestamp();
    }

    public function render($isSinglePost = false) {
        $a = htmlspecialchars($this->author);
        $t = nl2br(htmlspecialchars($this->text));
        return "<div class='comment'><b>{$a}</b> "
             . "<small>({$this->createdAt})</small><br>{$t}</div>";
    }
}

// Шаг 4: Класс Post (композиция: хранит массив объектов Comment, а также лайки)
class Post implements Renderable {
    use Timestampable;

    public $id;
    public $author;
    public $title;
    public $text;
    public $likes = 0;             // Пункт 1 СР: счетчик лайков
    private $comments = [];        // Массив объектов Comment

    public function __construct($id, $author, $title, $text, $likes = 0) {
        $this->id     = (int)$id;
        $this->author = trim($author) !== "" ? trim($author) : "Гость";
        $this->title  = $title;
        $this->text   = $text;
        $this->likes  = (int)$likes;
        $this->initTimestamp();
    }

    public function addComment(Comment $c) {
        $this->comments[] = $c;
    }

    public function getComments() {
        return $this->comments;
    }

    public function commentsCount() {
        return count($this->comments);
    }

    public function like() {
        $this->likes++;
    }

    public function render($isSinglePost = false) {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        
        $html  = "<div class='post'>";
        
        // Пункт 3 СР: заголовки постов в общем списке — ссылки на отдельную страницу
        if (!$isSinglePost) {
            $html .= "<h2><a href='index.php?post={$this->id}' style='text-decoration:none; color:#1b365d;'>{$t}</a></h2>";
            
            // Анонс: первые 120 символов + ссылка «Читать далее»
            $plainText = strip_tags($this->text);
            if (mb_strlen($plainText) > 120) {
                $snippet = htmlspecialchars(mb_substr($plainText, 0, 120)) . "...";
                $html .= "<p>{$snippet} <a href='index.php?post={$this->id}'>Читать далее →</a></p>";
            } else {
                $html .= "<p>" . nl2br(htmlspecialchars($this->text)) . "</p>";
            }
        } else {
            // Полный текст поста на отдельной странице
            $html .= "<h2>{$t}</h2>";
            $html .= "<p>" . nl2br(htmlspecialchars($this->text)) . "</p>";
        }

        $html .= "<small class='post-meta'>Автор: <b>{$a}</b> • {$this->createdAt} • "
               . "комментариев: {$this->commentsCount()} • "
               . "<a href='index.php?like={$this->id}' class='like-btn'>❤ {$this->likes}</a></small>";
        
        $html .= "</div>";
        return $html;
    }
}

// Шаг 5: Класс Blog (коллекция, сохранение/загрузка JSON)
class Blog {
    private $posts = [];
    private $file = "blog.json";

    public function addPost(Post $p) {
        array_unshift($this->posts, $p); // новые посты в начало
    }

    public function all() {
        return $this->posts;
    }

    public function nextId() {
        $max = 0;
        foreach ($this->posts as $p) {
            if ($p->id > $max) $max = $p->id;
        }
        return $max + 1;
    }

    public function findPost($id) {
        foreach ($this->posts as $p) {
            if ($p->id === $id) return $p;
        }
        return null;
    }

    public function removePost($id) {
        $this->posts = array_values(array_filter(
            $this->posts, fn($p) => $p->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->posts as $p) {
            $comments = [];
            foreach ($p->getComments() as $c) {
                $comments[] = [
                    "author" => $c->author,
                    "text" => $c->text,
                    "createdAt" => $c->createdAt
                ];
            }
            $data[] = [
                "id"        => $p->id,
                "author"    => $p->author,
                "title"     => $p->title,
                "text"      => $p->text,
                "likes"     => $p->likes,
                "createdAt" => $p->createdAt,
                "comments"  => $comments
            ];
        }
        file_put_contents(
            $this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $likes = $a["likes"] ?? 0;
            $p = new Post($a["id"], $a["author"], $a["title"], $a["text"], $likes);
            $p->createdAt = $a["createdAt"];
            foreach ($a["comments"] ?? [] as $ca) {
                $c = new Comment($ca["author"], $ca["text"]);
                $c->createdAt = $ca["createdAt"];
                $p->addComment($c);
            }
            $this->posts[] = $p;
        }
    }
}

// --- Шаг 6: Контроллер и обработчики действий ---
$blog = new Blog();
$blog->load();

// Определение роли текущего пользователя
$role = $_GET["role"] ?? "author";
$user = ($role === "admin") ? new Admin("Администратор") : new User("Автор блога");

// 1. Публикация нового поста (POST)
if (isset($_POST["title"], $_POST["text"])) {
    $title  = trim($_POST["title"]);
    $text   = trim($_POST["text"]);
    $author = trim($_POST["author"] ?? ""); // Пункт 2 СР: кастомное имя автора поста

    if ($title !== "" && $text !== "") {
        $postAuthor = $author !== "" ? $author : $user->name;
        $blog->addPost(new Post($blog->nextId(), $postAuthor, $title, $text));
        $blog->save();
    }
    header("Location: index.php" . ($role === "admin" ? "?role=admin" : ""));
    exit;
}

// 2. Добавление комментария (POST)
if (isset($_POST["comment_text"], $_POST["post_id"])) {
    $post = $blog->findPost((int)$_POST["post_id"]);
    $commentText = trim($_POST["comment_text"]);
    $commentAuthor = trim($_POST["comment_author"] ?? ""); // Пункт 2 СР: кастомное имя комментатора

    if ($post && $commentText !== "") {
        $commAuthor = $commentAuthor !== "" ? $commentAuthor : "Гость";
        $post->addComment(new Comment($commAuthor, $commentText));
        $blog->save();
    }
    
    $redirectUrl = "index.php?";
    if (isset($_GET["post"])) $redirectUrl .= "post=" . (int)$_GET["post"] . "&";
    if ($role === "admin") $redirectUrl .= "role=admin";
    header("Location: " . rtrim($redirectUrl, "&?"));
    exit;
}

// 3. Обработка лайков (GET ?like=ID) (Пункт 1 СР)
if (isset($_GET["like"])) {
    $post = $blog->findPost((int)$_GET["like"]);
    if ($post) {
        $post->like();
        $blog->save();
    }
    $redirectUrl = "index.php?";
    if (isset($_GET["post"])) $redirectUrl .= "post=" . (int)$_GET["post"] . "&";
    if ($role === "admin") $redirectUrl .= "role=admin";
    header("Location: " . rtrim($redirectUrl, "&?"));
    exit;
}

// 4. Удаление поста — ТОЛЬКО для администратора
if (isset($_GET["delete"]) && $user->canDelete()) {
    $blog->removePost((int)$_GET["delete"]);
    $blog->save();
    header("Location: index.php?role=admin");
    exit;
}

// Пункт 3 СР: Логика вывода (один пост или весь список)
$singlePostId = isset($_GET["post"]) ? (int)$_GET["post"] : null;
$postsToShow = [];
$isSingle = false;

if ($singlePostId !== null) {
    $found = $blog->findPost($singlePostId);
    if ($found) {
        $postsToShow = [$found];
        $isSingle = true;
    }
} else {
    $postsToShow = $blog->all();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мини-блог</title>
    <style>
        body { font-family: Calibri, sans-serif; max-width: 720px; margin: 30px auto; background: #f4f6f8; }
        .container { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        h1 { color: #1b365d; margin-top: 0; }
        .post { border: 1px solid #d1d5db; border-radius: 8px; padding: 15px 18px; margin: 16px 0; background: #fff; }
        .post h2 { margin-top: 0; margin-bottom: 8px; color: #1b365d; }
        .post-meta { color: #6b7280; display: block; margin-top: 8px; }
        .comment { background: #f9fafb; border-left: 3px solid #9ca3af; border-radius: 4px; padding: 8px 12px; margin: 8px 0; font-size: 14px; }
        form { background: #eef2fb; padding: 14px; border-radius: 8px; margin: 14px 0; }
        input[type=text], textarea { width: 100%; padding: 8px; margin: 4px 0 10px 0; box-sizing: border-box; border: 1px solid #ccc; border-radius: 4px; font-family: inherit; }
        textarea { resize: vertical; }
        button { background: #1b365d; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; font-size: 14px; }
        button:hover { background: #2b547e; }
        .role-panel { background: #e8f0fe; padding: 10px 14px; border-left: 4px solid #1b365d; border-radius: 4px; margin-bottom: 16px; }
        .like-btn { color: #dc2626; text-decoration: none; font-weight: bold; margin-left: 6px; }
        .del-btn { color: #dc2626; text-decoration: none; font-size: 14px; font-weight: bold; display: inline-block; margin-top: 8px; }
        .back-link { display: inline-block; margin-bottom: 12px; color: #1b365d; text-decoration: none; font-weight: bold; }
    </style>
</head>
<body>

<div class="container">
    <h1>Мини-блог</h1>
    
    <div class="role-panel">
        Вы вошли как: <b><?= htmlspecialchars($user->name) ?></b> (<?= $user->getRole() ?>) | 
        <a href="?role=admin<?= $singlePostId ? '&post='.$singlePostId : '' ?>">Войти как админ</a> | 
        <a href="index.php<?= $singlePostId ? '?post='.$singlePostId : '' ?>">Войти как автор</a>
    </div>

    <?php if ($isSingle): ?>
        <a class="back-link" href="index.php<?= $role === 'admin' ? '?role=admin' : '' ?>">← Назад к списку постов</a>
    <?php endif; ?>

    <!-- Форма публикации нового поста -->
    <form method="post">
        <b>Опубликовать новый пост</b>
        <input type="text" name="author" placeholder="Ваше имя (необязательно)">
        <input type="text" name="title" placeholder="Заголовок поста" required>
        <textarea name="text" rows="4" placeholder="Текст поста..." required></textarea>
        <button type="submit">Опубликовать</button>
    </form>

    <hr style="border:0; border-top:1px solid #e0e4e8; margin:20px 0;">

    <!-- Вывод постов -->
    <?php foreach ($postsToShow as $post): ?>
        <?php if (!$post) { echo "<p>Пост не найден.</p>"; continue; } ?>
        
        <?= $post->render($isSingle) ?>

        <div style="margin-left: 20px; margin-top: 10px;">
            <h4 style="margin: 10px 0 6px 0; color: #374151;">Комментарии:</h4>
            <?php foreach ($post->getComments() as $c): ?>
                <?= $c->render() ?>
            <?php endforeach; ?>

            <!-- Форма добавления комментария -->
            <form method="post" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                <input type="hidden" name="post_id" value="<?= $post->id ?>">
                <input type="text" name="comment_author" placeholder="Ваше имя...">
                <input type="text" name="comment_text" placeholder="Ваш комментарий..." required>
                <button type="submit">Отправить комментарий</button>
            </form>
        </div>

        <?php if ($user->canDelete()): ?>
            <a class="del-btn" href="?role=admin&delete=<?= $post->id ?>" onclick="return confirm('Удалить этот пост?')">🗑 Удалить пост (Админ)</a>
        <?php endif; ?>

        <hr style="border:0; border-top:1px dashed #d1d5db; margin:20px 0;">
    <?php endforeach; ?>

    <?php if (count($postsToShow) === 0): ?>
        <p>Постов пока нет.</p>
    <?php endif; ?>
</div>

</body>
</html>