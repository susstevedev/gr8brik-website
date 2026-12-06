<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/profile.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/notifications.php';
require_once $_SERVER['DOCUMENT_ROOT'] . "/const/utils/time.php";
require_once $_SERVER['DOCUMENT_ROOT'] . "/const/toMarkdown.php";

$page_limit = 10;

$conn = Database::get(DB_NAME3);
$user_conn = Database::get(DB_NAME);

if (loggedin()) {
    $id = $current_user->id ?? 0;
}

function gettopic($conn, $post_id) {
    $dbf = DB_NAME3;
    $dbu = DB_NAME;

    $stmt = $conn->prepare(
        "SELECT t.id, t.userid, u.username, p.picture, t.title, t.timestamp, t.edited, t.views, t.status
        FROM {$dbf}.messages t
        INNER JOIN {$dbu}.users u
        ON u.id = t.userid
        LEFT JOIN {$dbu}.user_profiles p
        ON p.userid = t.userid
        WHERE t.id = ?
        AND (t.parent IS NULL OR t.parent = 0)
        AND t.deleted_at IS NULL
        AND u.deactive IS NULL
        AND u.suspended = 0"
    );
    $stmt->bind_param("i", $post_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $post_row = $result->fetch_assoc();

    if (!$post_row) {
        http_response_code(404);
        return ['success' => false, 'error' => "This conversation does not exist."];
    }

    $title = $post_row['title'];
    $user_id = $post_row['userid'];
    $date = $post_row['timestamp'];
    $views = $post_row['views'];
    $category = $post_row['status'];
    $edit_date = $post_row['edited'] ?? null;

    $user_name = $post_row['username'] ?? null;
    $user_picture = $post_row['picture'] ?? null;

    if (!isset($_SESSION['viewed_post_ids'])) {
        $_SESSION['viewed_post_ids'] = [];
    }

    if (!in_array($post_id, $_SESSION['viewed_post_ids'])) {
        $view_stmt = $conn->prepare("UPDATE messages SET views = views + 1 WHERE id = ?");
        $view_stmt->bind_param("i", $post_id);
        $view_stmt->execute();
        $_SESSION['viewed_post_ids'][] = $post_id;
    }

    if ($category === "deleted") {
        http_response_code(404);
        return ['success' => false, 'error' => "This conversation has been removed because it violated our <a href='/rules'>rules</a>."];
    }

    //you would probably like to know what categories exist
    //in the database table it should be an enum with the values
    //'pinned','pinnedLocked','deleted','nolist','locked','general'
    //pinned = pinned to top of index page
    //pinnedLocked = like pinned but locked from new replies
    //locked = locked from new replies
    //general = should be the default for new threads
    //nolist = unlisted
    //deleted = removed by admin

    $data = [
        'success' => true,
        'id' => $post_id,
        'user' => [
            'id' => $user_id,
            'name' => $user_name,
            'picture' => $user_picture,
        ],
        'date' => $date,
        'edit_date' => $edit_date,
        'views' => $views,
        'category' => $category,
        'title' => $title,
    ];

    return $data ?? [];
}

function getreplies($post_id, $page) {
    global $page_limit, $conn, $user_conn;

    $dbf = DB_NAME3;
    $dbu = DB_NAME;

    $offset = ($page - 1) * $page_limit;
    $rows = [];
    $blocked = [];

    $stmt = $conn->prepare(
        "SELECT t.id, t.parent, t.content, t.timestamp, t.edited, u.id AS userid, u.username, u.admin AS user_admin, u.email AS user_email, p.picture, p.verified_badge, p.private_profile
        FROM {$dbf}.messages t
        LEFT JOIN {$dbu}.users u
        ON u.id = t.userid
        LEFT JOIN {$dbu}.user_profiles p
        ON p.userid = t.userid
        WHERE (t.parent = ? OR t.id = ?)
        AND t.deleted_at IS NULL
        AND u.deactive IS NULL
        AND u.suspended = 0
        ORDER BY timestamp ASC
        LIMIT ? OFFSET ?"
    );
    $stmt->bind_param("iiii", $post_id, $post_id, $page_limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $rows[$row['id']] = $row;
    }

    if (!empty($rows)) {
        $userIds = array_column($rows, 'userid');

        if (loggedin()) {
            $placeholders = implode(',', array_fill(0, count($userIds), '?'));
            $params = array_merge($userIds, $userIds);
            $types = str_repeat('i', count($params));

            $stmt = $user_conn->prepare(
                "SELECT userid, profileid
                FROM user_blocks
                WHERE userid IN ($placeholders)
                OR profileid IN ($placeholders)"
            );
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $block_userid = (int)$row['userid'];
                $block_profileid = (int)$row['profileid'];

                //A user in our list blocked someone else
                if (isset($userIds[$block_userid]) && $block_userid !== $block_profileid) {
                    $blocked[$block_profileid]['you_blocked'] = true;
                }

                //Someone else blocked a user in our list
                if (isset($userIds[$block_profileid]) && $block_profileid !== $block_userid) {
                    $blocked[$block_profileid]['they_blocked'] = true;
                }
            }
        }
    } else {
        http_response_code(404);
        return [];
    }

    return [
        'blocked' => $blocked,
        'rows' => $rows,
    ];
}

function createtopic($title, $post) {
	global $id, $conn, $user_conn;
	$Response = new stdClass();

	if (loggedin()) {
		$title = $_POST['title'] ?? '';
		$post = Formatter::prepare($_POST['description'] ?? '');
		$date = date("Y-m-d H:i:s");
		$now = time();
		$category = 'general';

        if (!empty($post) && !empty($title)) {
            $conn = Database::get(DB_NAME3);
			$conn2 = Database::get(DB_NAME);

            $stmt = $conn->prepare("INSERT INTO messages (userid, title, last_active_time, status, content, timestamp) VALUES (?, ?, ?, ?, ?, ?)");

            if ($stmt) {
                $stmt->bind_param("isisss", $id, $title, $now, $category, $post, $date);
                if ($stmt->execute()) {
                    $Response->topicId = $conn->insert_id;

					$notifications = new Notifications($conn2);
					$notifications->subscribe($id, 'forum_reply', $Response->topicId);

					$Response->success = true;
					$Response->message = "Topic Posted";
					$Response->url = "/topic/" . $Response->topicId;

					return $Response;
                } else {
                    $msg = $stmt->error;
                }
                $stmt->close();
            } else {
                $msg = $conn->error;
            }
            $conn->close();
        } else {
            $msg = "Post body or title is empty.";
        }
    } else {
        $msg = "Please login to post.";
    }
	
	$Response->success = false;
	$Response->message = $msg;
	return $Response;
}

function getreplycount($post_id) {
    global $page_limit, $conn;

    $dbf = DB_NAME3;
    $dbu = DB_NAME;

    $sql =
    "SELECT COUNT(*) as reply_count
    FROM {$dbf}.messages m
    INNER JOIN {$dbf}.messages t
    ON t.id = ?
    INNER JOIN {$dbu}.users u
    ON u.id = t.userid
    WHERE (m.parent = ? OR m.id = ?)
    AND t.deleted_at IS NULL
    AND m.deleted_at IS NULL
    AND u.deactive IS NULL
    AND u.suspended = 0";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$post_id, $post_id, $post_id]);
    $result = $stmt->get_result();

    $reply_count = $result->fetch_assoc()['reply_count'] ?? 0;
    $total_pages = ceil($reply_count / $page_limit);

    return [
        'replies' => $reply_count,
        'total_pages' => $total_pages,
    ];
}

function userreplycount(int $userid) : int {
    global $conn;

    $dbf = DB_NAME3;
    $dbu = DB_NAME;

    $stmt = $conn->prepare("SELECT COUNT(*) as reply_count FROM {$dbf}.messages m INNER JOIN {$dbu}.users u ON u.id = m.userid WHERE u.id = ? AND m.deleted_at IS NULL AND u.deactive IS NULL");
    $stmt->execute([$userid]);
    $result = $stmt->get_result();

    return $result->fetch_assoc()['reply_count'] ?? 0;
}

/**
 * Return object that includes a random bullshit sentence (raw and markdown)
 */
function RandomWord() {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/Autoloader.php';

    try {
        $file = $_SERVER['DOCUMENT_ROOT'] . '/lib/static/forum/randomwords.json';

        if (!file_exists($file)) {
            throw new Exception($file . ' Not Found');
        }

        $jsonstr = file_get_contents($file);

        try {
            $jsonobj = json_decode($jsonstr, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            exit('JSON ERROR: ' . $e->getMessage());
        }

        $words = $jsonobj->__Words->__Markdown;
        $random = $words[array_rand($words)];

        $Word = new stdClass();
        $Word->Display = htmlentities($random);
        $Word->Markdown = Slimdown::render($random);

        return $Word;
    } catch (Exception $e) {
        exit($e->getMessage());
    }
}
?>