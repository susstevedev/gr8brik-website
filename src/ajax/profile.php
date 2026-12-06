<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/notifications.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/profile.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/toMarkdown.php';

if (isset($_GET['followed_by'])) {
    header('Content-Type: application/json');

    if (!loggedin()) {
        http_response_code(401);
        echo json_encode(['error' => 'not logged in', 'success' => false]);
        exit;
    }

    $profile_id = isset($_GET['userid']) ? $_GET['userid'] : (int)$_GET['followed_by'];
    $current_user_id = $current_user->id ?? 0;
    $followed_by = [];
    $rows = [];

    if(!User::getUser($profile_id) && (User::isPrivate($profile_id) && !User::isFollowing($profile_id))) {
        http_response_code(404);
        echo json_encode(['error' => 'invalid account id', 'success' => false]);
        exit;
    }

    $conn = Database::get(DB_NAME);

    //selects user follow row(s), selects users actual account, fliters invalid accounts
    $query = "SELECT DISTINCT u.id, u.username, p.picture_small
        FROM follow f1
        INNER JOIN follow f2 ON f1.userid = f2.profileid
        INNER JOIN users u ON f1.userid = u.id
        LEFT JOIN user_profiles p ON f1.userid = p.userid
        WHERE f1.profileid = ? 
        AND f2.userid = ?
        AND u.deactive IS NULL
        AND u.suspended = 0
        AND p.private_profile = 0
        ORDER BY u.id DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $profile_id, $current_user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $followed_by = [];
    $rows = [];

    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }

    if(!empty($rows)) {
        foreach($rows as $row) {
            $followed_by[] = [
                'url' => '/@' . urlencode($row['username'] ?? ''),
                'userid' => $row['id'] ?? 0, 
                'pfp' => $row['picture_small'] ?? '/img/no_image.png',
                'username' => htmlspecialchars($row['username'] ?? '')
            ];
        }
    }

    $stmt->close();

    http_response_code(200);
    echo json_encode($followed_by);
    exit;
}

//replacement for the old one
if(isset($_GET['profile']) && (isset($_GET['actorId']) || isset($_GET['actorName']))) {
    header('Content-Type: application/json');

    $profile = $_GET['actorId'] ?? $_GET['actorName'] ?? null;
    $use_name = isset($_GET['actorName']) ? true : false;

    $data = UserProfile::get($profile, $_SESSION['csrf'], $use_name);
    echo json_encode($data);
    exit;
}

if(isset($_GET['user_content']) && isset($_GET['userid']) && isset($_GET['page'])) {
    $current_user_id = 0;
    if(loggedin() && isset($current_user)) {
        $current_user_id = $current_user->id;
    }

    $UserContent = new UserContent($current_user_id, $_GET['userid']);

    if(isset($_GET['cre'])) {
        header('Content-Type: application/json');

        $page = $_GET['page'] ?? 0;
        $creations = $UserContent->returnModels($page);

        echo json_encode($creations);
        exit;
    }

    if(isset($_GET['topics'])) {
        header('Content-Type: application/json');

        $page = $_GET['page'] ?? 0;
        $posts = $UserContent->returnForums($page);

        echo json_encode($posts);
        exit;
    }

    if(isset($_GET['favs'])){
        header('Content-Type: application/json');

        $page = $_GET['page'] ?? 0;
        $result = $UserContent->returnLikedModels($page);
        echo json_encode($result);
        exit;
    }

    if(isset($_GET['comments'])) {
        header('Content-Type: application/json');

        $page = $_GET['page'] ?? 0;
        $comments = $UserContent->returnComments($page);
        echo json_encode($comments);
        exit;
    }
}
?>