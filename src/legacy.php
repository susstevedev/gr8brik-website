<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';

$db_forum = Database::get(DB_NAME3);
$db_user = Database::get(DB_NAME);
$db_creation = Database::get(DB_NAME2);

if(isset($_GET['forum']) && isset($_GET['id'])) {
    $threadId = $_GET['id'];

    $stmt = $db_forum->prepare(
        "SELECT t.id, c.slug
        FROM forum_threads t
        INNER JOIN forum_categories c
        ON t.category = c.id
        WHERE t.id = ?
        AND t.is_removed = 0"
    );
    $stmt->execute([$threadId]);
    $result = $stmt->get_result();
    $post_row = $result->fetch_assoc();

    if (!$post_row) {
        http_response_code(404);
        exit;
    }

    $slug = $post_row['slug'];
    $threadId = $post_row['id'];

    $url = "/com/{$slug}/{$threadId}/1";
    header("Location: {$url}");
    exit;
}

if(isset($_GET['creation']) && isset($_GET['id'])) {
    $creId = $_GET['id'];

    $stmt = $db_creation->prepare(
        "SELECT c.id
        FROM model c
        WHERE c.id = ?
        AND c.removed = 0"
    );
    $stmt->execute([$creId]);
    $result = $stmt->get_result();
    $cre_row = $result->fetch_assoc();

    if (!$cre_row) {
        http_response_code(404);
        exit;
    }

    $creId = $cre_row['id'];

    $url = "/creations/{$creId}";
    header("Location: {$url}");
    exit;
}
exit;
?>