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
        $file = $_SERVER['DOCUMENT_ROOT'] . '/lib/static/randomwords.json';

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

class AnotherForumRefactor {
    public mysqli $db_forum;
    public mysqli $db_user;

    public function __construct($db_forum, $db_user) {
        $this->db_forum = $db_forum;
        $this->db_user = $db_user;
    }

    /**
     * Retreive a thread
     */
    public function get(int $threadID) {
        $dbf = DB_NAME3;
        $dbu = DB_NAME;

        $stmt = $this->db_forum->prepare(
            "SELECT t.id, t.userid, t.category, t.title, t.created, t.views, t.is_locked, t.is_pinned, u.username, p.picture, c.name AS cat_name, c.slug AS cat_slug
            FROM {$dbf}.forum_threads t
            INNER JOIN {$dbf}.forum_categories c
            ON c.id = t.category
            LEFT JOIN {$dbu}.users u
            ON u.id = t.userid AND u.deactive IS NULL
            LEFT JOIN {$dbu}.user_profiles p
            ON p.userid = t.userid
            WHERE t.id = ?
            AND t.is_removed = 0
            AND u.suspended = 0"
        );
        $stmt->bind_param("i", $threadID);
        $stmt->execute();
        $result = $stmt->get_result();
        $post_row = $result->fetch_assoc();

        if (!$post_row) {
            http_response_code(404);
            return ['success' => false, 'error' => "This conversation does not exist."];
        }

        $title = $post_row['title'];
        $user_id = $post_row['userid'];
        $date = $post_row['created'];
        $views = $post_row['views'];
        $category_name = $post_row['cat_name'];
        $category_slug = $post_row['cat_slug'];
        $user_name = $post_row['username'] ?? null;
        $user_picture = $post_row['picture'] ?? null;

        if (!isset($_SESSION['viewed_post_ids'])) {
            $_SESSION['viewed_post_ids'] = [];
        }

        if (!in_array($threadID, $_SESSION['viewed_post_ids'])) {
            $view_stmt = $this->db_forum->prepare("UPDATE forum_threads SET views = views + 1 WHERE id = ?");
            $view_stmt->bind_param("i", $threadID);
            $view_stmt->execute();
            $_SESSION['viewed_post_ids'][] = $threadID;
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

        //edit 12/16/26 rest in piss old forum schema

        return [
            'success' => true,
            'id' => $threadID,
            'user' => [
                'id' => $user_id,
                'name' => $user_name,
                'picture' => $user_picture,
            ],
            'date' => $date,
            'views' => $views,
            'category' => [
                'name' => $category_name,
                'slug' => $category_slug,
            ],
            'title' => $title,
            'is_locked' => $post_row['is_locked'],
            'is_pinned' => $post_row['is_pinned']
        ];
    }

    public function threadReplies($threadID, $page) {
        global $page_limit, $current_user;

        $dbf = DB_NAME3;
        $dbu = DB_NAME;

        $offset = ($page - 1) * $page_limit;
        $rows = [];
        $posts = [];
        $blocked = [];

        $stmt = $this->db_forum->prepare(
            "SELECT t.id, t.content, t.created, t.edited, t.userid, u.username, u.admin AS user_admin, p.picture AS profile_picture, p.verified_badge, p.private_profile
            FROM {$dbf}.forum_posts t
            LEFT JOIN {$dbu}.users u
            ON u.id = t.userid
            LEFT JOIN {$dbu}.user_profiles p
            ON p.userid = t.userid
            WHERE t.thread = ?
            AND t.is_removed = 0
            AND u.deactive IS NULL
            AND u.verify_token IS NULL
            AND u.suspended = 0
            ORDER BY created ASC
            LIMIT ? OFFSET ?"
        );
        $stmt->bind_param("iii", $threadID, $page_limit, $offset);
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

                $stmt = $this->db_user->prepare(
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

            foreach ($rows as $id => $row) {
                $post_valid = true;
				$date = $row['created'] ?? null;
				$edited = $row['edited'] ?? null;

				$user_id = $row['userid'] ?? null;
				$username = $row['username'] ?? '[deleted]';

                $user_blocked = isset($blocked[$user_id]['they_blocked']) ? true : false;

                if ($user_blocked) {
                    $message = ErrorRegistry::get('topic_reply', 'user_blocked');
                    $post_valid = false;
                }

                if($post_valid) {
                    $posts[$id] = [
                        'success' => true,
                        'id' => $id,
                        'username' => $username,
                        'user_reply_count' => userreplycount($user_id),
                        'user_admin' => $row['user_admin'] ?? false,
                        'profile_picture' => $row['profile_picture'] ?? '/img/no_image.png',
                        'verify_badge' => $row['verified_badge'] ?? false,
                        'is_private' => $row['private_profile'] ?? false,
                        'content' => $row['content'] ?? '?',
                        'content_formatted' => Formatter::render($row['content'] ?? '?'),
                        'can_modify' => ($current_user->admin || trim($current_user->id) === trim($user_id)),
                        'date' => $date,
                        'edited' => $edited
                    ];
                } else {
                    $posts[$id] = [
                        'success' => false,
                        'id' => $id,
                        'error' => [
                            'message' => $message ?? null
                        ],
                    ];
                }
            }
        } else {
            http_response_code(404);
            return [];
        }

        return $posts;
    }
}
?>