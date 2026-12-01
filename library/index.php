<?php
session_start();
require_once __DIR__ . '/config.php';

// Экранирование текста перед выводом в HTML.
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Сообщение показывается после перенаправления, чтобы форма не отправлялась повторно при обновлении страницы.
function redirectWithMessage($message, $type = 'success')
{
    $_SESSION['flash'] = array(
        'message' => $message,
        'type' => $type
    );

    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    // Добавление новой книги.
    if ($action === 'add') {
        $title = isset($_POST['title']) ? trim($_POST['title']) : '';
        $author = isset($_POST['author']) ? trim($_POST['author']) : '';

        if ($title === '' || $author === '') {
            redirectWithMessage('Заполни название книги и автора.', 'danger');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO books (title, author, taken_by) VALUES (:title, :author, NULL)'
        );
        $stmt->execute(array(
            ':title' => $title,
            ':author' => $author
        ));

        redirectWithMessage('Книга успешно добавлена.');
    }

    // Выдача свободной книги читателю.
    if ($action === 'issue') {
        $bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
        $takenBy = isset($_POST['taken_by']) ? trim($_POST['taken_by']) : '';

        if ($bookId <= 0 || $takenBy === '') {
            redirectWithMessage('Укажи, кто берёт книгу.', 'danger');
        }

        $stmt = $pdo->prepare(
            "UPDATE books
             SET taken_by = :taken_by
             WHERE id = :id AND (taken_by IS NULL OR taken_by = '')"
        );
        $stmt->execute(array(
            ':taken_by' => $takenBy,
            ':id' => $bookId
        ));

        if ($stmt->rowCount() > 0) {
            redirectWithMessage('Книга выдана читателю: ' . $takenBy . '.');
        }

        redirectWithMessage('Не удалось выдать книгу: возможно, её уже взяли.', 'warning');
    }

    // Возврат книги в библиотеку.
    if ($action === 'return') {
        $bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;

        if ($bookId <= 0) {
            redirectWithMessage('Не удалось определить книгу.', 'danger');
        }

        $stmt = $pdo->prepare(
            "UPDATE books SET taken_by = NULL WHERE id = :id AND taken_by IS NOT NULL AND taken_by <> ''"
        );
        $stmt->execute(array(':id' => $bookId));

        if ($stmt->rowCount() > 0) {
            redirectWithMessage('Книга возвращена в библиотеку.');
        }

        redirectWithMessage('Эта книга уже свободна.', 'warning');
    }
}

$flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : null;
unset($_SESSION['flash']);

// Получаем все книги из базы данных.
$stmt = $pdo->query('SELECT id, title, author, taken_by FROM books ORDER BY id DESC');
$books = $stmt->fetchAll();
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Библиотека</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <main class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="d-flex align-items-center gap-2 mb-4">
                    <span class="fs-2" aria-hidden="true">📚</span>
                    <h1 class="h2 mb-0">Библиотека</h1>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?php echo e($flash['type']); ?> alert-dismissible fade show" role="alert">
                        <?php echo e($flash['message']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Закрыть"></button>
                    </div>
                <?php endif; ?>

                <section class="card shadow-sm mb-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Добавить книгу</h2>
                        <form method="post" action="index.php" class="row g-2">
                            <input type="hidden" name="action" value="add">
                            <div class="col-md-5">
                                <label for="title" class="visually-hidden">Название книги</label>
                                <input type="text" class="form-control" id="title" name="title" placeholder="Название" maxlength="255" required>
                            </div>
                            <div class="col-md-5">
                                <label for="author" class="visually-hidden">Автор</label>
                                <input type="text" class="form-control" id="author" name="author" placeholder="Автор" maxlength="255" required>
                            </div>
                            <div class="col-md-2 d-grid">
                                <button type="submit" class="btn btn-primary">Добавить</button>
                            </div>
                        </form>
                        <p class="text-secondary small mt-2 mb-0">Новая книга автоматически получает статус «Свободна».</p>
                    </div>
                </section>

                <section class="card shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h5 mb-0">Список книг</h2>
                            <span class="badge text-bg-secondary">Всего: <?php echo count($books); ?></span>
                        </div>

                        <?php if (count($books) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover align-middle mb-0">
                                    <thead class="table-dark">
                                        <tr>
                                            <th scope="col">Название</th>
                                            <th scope="col">Автор</th>
                                            <th scope="col">Статус</th>
                                            <th scope="col" style="min-width: 230px;">Действие</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($books as $book): ?>
                                            <tr>
                                                <td><?php echo e($book['title']); ?></td>
                                                <td><?php echo e($book['author']); ?></td>
                                                <td>
                                                    <?php if (empty($book['taken_by'])): ?>
                                                        <span class="badge text-bg-success">Свободна</span>
                                                    <?php else: ?>
                                                        <span class="badge text-bg-danger">У <?php echo e($book['taken_by']); ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (empty($book['taken_by'])): ?>
                                                        <form method="post" action="index.php" class="d-flex gap-2">
                                                            <input type="hidden" name="action" value="issue">
                                                            <input type="hidden" name="book_id" value="<?php echo (int)$book['id']; ?>">
                                                            <input type="text" name="taken_by" class="form-control form-control-sm" placeholder="Кто взял" maxlength="255" aria-label="Кто взял книгу" required>
                                                            <button type="submit" class="btn btn-sm btn-outline-primary">Выдать</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form method="post" action="index.php">
                                                            <input type="hidden" name="action" value="return">
                                                            <input type="hidden" name="book_id" value="<?php echo (int)$book['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-success">Вернуть</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-secondary mb-0">Пока книг нет. Добавь первую книгу с помощью формы выше.</p>
                        <?php endif; ?>
                    </div>
                </section>

                <p class="text-secondary small mt-3 mb-0">Данные сохраняются в базе MySQL и не пропадают после обновления страницы.</p>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
