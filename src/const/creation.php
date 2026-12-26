<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/notifications.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/numbers.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/toMarkdown.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/safe_url_id.php';

$conn = Database::get(DB_NAME2);
$conn2 = Database::get(DB_NAME);

/**
 * Validate creation json
 */
function valid_json_creation(array $decoded_json): bool|array {
    if ($decoded_json === null || json_last_error() !== JSON_ERROR_NONE) {
        return ['error' => 'Empty JSON'];
    }

    if(!isset($decoded_json['metadata'])) {
        return ['error' => 'Empty metadata array'];
    }

    if(!isset($decoded_json['camera'])) {
        return ['error' => 'Empty camera'];
    }

    if(!isset($decoded_json['camera']['x']) || !isset($decoded_json['camera']['y']) || !isset($decoded_json['camera']['z'])) {
        return ['error' => 'Bad camera'];
    }

    if(!isset($decoded_json['metadata']['file_version'])) {
        return ['error' => 'Empty file version'];;
    }

    if(!(int)$decoded_json['metadata']['file_version'] < 1.2) {
        return ['error' => 'Bad file version'];
    }

    if(!isset($decoded_json['blocks'])) {
        return ['error' => 'Empty parts array'];
    }

    return true;
}

/**
 * Save creation to database
 */
function save_creation($build_id, $name, $desc, $modelJson, $visible, $screenshot_data, ?bool $can_edit = true, ?bool $enable_comments = true) {
    global $current_user, $conn, $conn2;

    if (!loggedin() || !isset($current_user)) {
        http_response_code(401);
        return ['error' => ErrorRegistry::get('auth', 'unauthed')];
    }

    $user = $current_user->id ?? 0;

    if (empty($modelJson)) {
        http_response_code(400);
        return ['error' => ErrorRegistry::get('creation', 'format_invalid')];
    }

    $desc = Formatter::prepare($desc ?: '');
    $name = Formatter::prepare($name ?: "Untitled Creation");
    $name_trim = preg_replace('/[^A-Za-z0-9]/', '_', $name);

    $visible = $visible ?: null;
    $build_id = $build_id ?: null;
    $can_edit = $can_edit ?: 0;
    $enable_comments = $enable_comments ?: 0;

    $modelJson = $modelJson ?: null;
    $screenshot_data = $screenshot_data ?: null;
    $decoded_json = json_decode($modelJson, true);
    $json_valid = valid_json_creation($decoded_json);

    if(!$json_valid) {
        http_response_code(400);
        return ['error' => ErrorRegistry::get('creation', 'format_invalid'), 'jsonError' => $json_valid];
    }

    if (!$visible || !in_array($visible, ['public', 'unlisted', 'private'], true)) {
        http_response_code(400);
        return ['error' => ErrorRegistry::get('creation', 'visibility_invalid')];
    }

    $updating = false;
    $existing = null;
	
	if($visible === 'public' && $current_user->verify_token !== null) {
		http_response_code(400);
        return ['error' => ErrorRegistry::get('creation', 'visibility_unverified')];
	}

    if (isset($_POST['build_id']) && $_POST['build_id'] !== null && $_POST['build_id'] !== "null") {
        $build_id = $_POST['build_id'];

        if ($build_id === false) {
            http_response_code(400);
            return ['error' => ErrorRegistry::get('creation', 'not_found')];
        }

        $stmt = $conn->prepare("SELECT id, pub_id, user, model, screenshot, size FROM model WHERE id = ? AND user = ? LIMIT 1");

        if (!$stmt) {
            http_response_code(500);
            return ['error' => ErrorRegistry::get('creation', 'not_found')];
        }

        $stmt->bind_param("ii", $build_id, $user);
        $stmt->execute();

        $result = $stmt->get_result();
        $existing = $result->fetch_assoc();
        $stmt->close();

        if (!$existing) {
            $updating = false; //so users can save other peoples creations
        } else {
            $updating = true;
        }
    }

    $db_json_path = '/cre/json/';
    $db_thumbnail_path = '/cre/image/';
    $file_id = $name_trim . '_' . bin2hex(random_bytes(16));
    $old_file_size = 0;

    switch ($updating) {
        case true:
            $file_name = $_SERVER['DOCUMENT_ROOT'] . $existing['model'];
            $db_file_name = $existing['model'];
            $old_file_size = (int)$existing['size'];

            if (!empty($existing['screenshot'])) {
                $screenshot_path = $_SERVER['DOCUMENT_ROOT'] . $existing['screenshot'];
                $db_screenshot = $existing['screenshot'];
            } else {
                $db_screenshot = $db_thumbnail_path . $file_id . ".webp";
                $screenshot_path = $_SERVER['DOCUMENT_ROOT'] . $db_screenshot;
            }

            break;

        case false:
            $pub_id = random_url_safe();

            $db_file_name = $db_json_path . $file_id . ".json";
            $db_screenshot = $db_thumbnail_path . $file_id . ".webp";

            $file_name = $_SERVER['DOCUMENT_ROOT'] . $db_file_name;
            $screenshot_path = $_SERVER['DOCUMENT_ROOT'] . $db_screenshot;

            break;
        
        default:
            return;
    }

    if (!is_dir($_SERVER['DOCUMENT_ROOT'] . $db_json_path)) {
        if(!mkdir($_SERVER['DOCUMENT_ROOT'] . $db_json_path)) {
            http_response_code(500);
            return ['error' => ErrorRegistry::get('creation', 'save_fail')];
        }
    }

    if (!is_dir($_SERVER['DOCUMENT_ROOT'] . $db_thumbnail_path)) {
        if(!mkdir($_SERVER['DOCUMENT_ROOT'] . $db_thumbnail_path)) {
            http_response_code(500);
            return ['error' => ErrorRegistry::get('creation', 'save_fail')];
        }
    }

    $db_file_size = strlen($modelJson);
    $stmt = $conn->prepare("SELECT COALESCE(SUM(size), 0) AS total_used FROM model WHERE user = ?");

    if (!$stmt) {
        http_response_code(500);
        return ['error' => ErrorRegistry::get('creation', 'storage_invalid')];
    }

    $stmt->bind_param("i", $user);
    $stmt->execute();
    $result = $stmt->get_result();
    $total = (int)$result->fetch_assoc()['total_used'];
    $stmt->close();

    $new_total = $total - $old_file_size + $db_file_size;

    if ($new_total > MODEL_STORAGE_LIMIT) {
        http_response_code(413);
        return ['error' => ErrorRegistry::get('creation', 'storage_max')];
    }

    if (file_put_contents($file_name, $modelJson) === false) {
        http_response_code(500);
        return ['error' => ErrorRegistry::get('creation', 'save_fail')];
    }

    if(empty($screenshot_data)) {
        http_response_code(400);
        return ['error' => ErrorRegistry::get('creation', 'thumbnail_encoding_bad')];
    } else if (!$screenshot_path) {
        http_response_code(500);
        return ['error' => ErrorRegistry::get('creation', 'thumbnail_save_fail')];
    } else {
        if (strpos($screenshot_data, 'data:image/png;base64,') === 0) {
            $base64_str = substr($screenshot_data, strlen('data:image/png;base64,'));
        } elseif (strpos($screenshot_data, 'data:image/webp;base64,') === 0) {
            $base64_str = substr($screenshot_data, strlen('data:image/webp;base64,'));
        } else {
            http_response_code(400);
            return ['error' => ErrorRegistry::get('creation', 'thumbnail_encoding_bad')];
        }

        $decoded_image = base64_decode($base64_str, true);

        if ($decoded_image === false) {
            http_response_code(400);
            return ['error' => ErrorRegistry::get('creation', 'thumbnail_encoding_bad')];
        }

        $image = imagecreatefromstring($decoded_image);

        if (!$image) {
            http_response_code(400);
            return ['error' => ErrorRegistry::get('creation', 'thumbnail_encoding_bad')];
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagedestroy($image);

        if (!imagewebp($image, $screenshot_path, APP_CONFIG['APP_FEATURES']['CREATION']['THUMBNAIL_MAX_QUALITY'])) {
            http_response_code(500);
            return ['error' => ErrorRegistry::get('creation', 'thumbnail_save_fail')];
        }
        imagedestroy($image);
    }

    $date = date("Y-m-d H:i:s");

    if ($updating) {
        $stmt = $conn->prepare(
            "UPDATE model SET
            model = ?, description = ?, name = ?, size = ?, screenshot = ?, visibility = ?, can_edit = ?, replies_enabled = ?
            WHERE id = ?
            AND user = ?"
        );

        if (!$stmt) {
            http_response_code(500);
            return ['error' => ErrorRegistry::get('creation', 'update_fail')];
        }

        $stmt->bind_param(
            "sssissiiii",
            $db_file_name,
            $desc,
            $name,
            $db_file_size,
            $db_screenshot,
            $visible,
            $can_edit,
            $enable_comments,
            $build_id,
            $user
        );

        if (!$stmt->execute()) {
            http_response_code(500);
            return ['error' => ErrorRegistry::get('creation', 'update_fail')];
        }
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO model
            (pub_id, user, model, description, name, date, size, screenshot, visibility, can_edit, replies_enabled)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        if (!$stmt) {
            http_response_code(500);
            return ['error' => ErrorRegistry::get('creation', 'save_fail')];
        }

        $stmt->bind_param(
            "sissssissii",
            $pub_id,
            $user,
            $db_file_name,
            $desc,
            $name,
            $date,
            $db_file_size,
            $db_screenshot,
            $visible,
            $can_edit,
            $enable_comments
        );

        if (!$stmt->execute()) {
            http_response_code(500);
            return ['error' => ErrorRegistry::get('creation', 'save_fail')];
        }

        $build_id = $conn->insert_id;
    }

    $url_view = $visible !== 'private' ? ('/creation?id=' . $build_id) : null;
    $url_modeler = $can_edit ? ('/modeler?build_id=' . $build_id) : null;
    $_SESSION['last_request'] = time();
    $stmt->close();

	$notifications = new Notifications($conn2);
    $notifications->subscribe($current_user->id, 'creation_fav', $build_id);
	$notifications->subscribe($current_user->id, 'comment', $build_id);

    return [
        'success' => true,
        'message' => $updating ? "Your Creation was updated successfully!" : "Your Creation was saved successfully!",
        'creation' => [
            'id' => $build_id,
            'pub_id' => $pub_id,
            'url' => $url_view,
            'name' => $name,
            'url_edit' => '/acc/creations?edit=' . $build_id,
            'url_modeler' => $url_modeler,
            'visibility' => $visible,
            'can_edit' => $can_edit,
        ],
        'user' => [
            'id' => $current_user->id,
            'name' => $current_user->username,
            'url' => '/@' . urlencode($current_user->username),
        ],
    ];
}

function fetch_build($model_id, $csrf, ?bool $pubId = false) {
    global $current_user, $conn, $conn2;

    if (empty($csrf) || !valid_csrf($csrf)) {
        return json_encode(["success" => false, "message" => ErrorRegistry::get('auth', 'bad_csrf')]);
    }

    if ($pubId !== true && !is_numeric($model_id)) {
        return json_encode(["success" => false, "message" => ErrorRegistry::get('creation', 'bad_id')]);
    }

    switch ($pubId) {
        case false:
            $sql = "SELECT * FROM model WHERE id = ?";
            break;

        case true:
            $sql = "SELECT * FROM model WHERE pub_id = ?";
            break;

        default:
            return;
    }

    $stmt = $conn->prepare($sql);
    $stmt->execute([$model_id]);
    $result = $stmt->get_result();
    $row2 = $result->fetch_assoc();

    if (!$row2) {
        http_response_code(404);
        return json_encode(["success" => false, "message" => ErrorRegistry::get('creation', 'not_found')]);
    }

    $model_id = $row2['id'];
    $id = loggedin() ? ($current_user->id ?? 0) : 0;
    $is_admin = (isset($current_user->admin) && $current_user->admin === true);
    $is_owner = (loggedin() && isset($current_user) && trim($id) === trim($row2['user']));
    $soft_message = '';

    if ($row2['removed'] === 1) {
        if(!$is_admin) {
            http_response_code(404);
            return json_encode(["success" => false, "message" => ErrorRegistry::get('creation', 'not_found')]);
        } else {
            $soft_message .= "This creation has been **removed** by an admin. This means that it\'s not visible to regular users.";
        }
    }

    if ($row2['visibility'] === 'private') {
        if (!$is_admin && !$is_owner) {
            http_response_code(404);
            return json_encode(["success" => false, "message" => ErrorRegistry::get('creation', 'not_found')]);
        } else {
            $soft_message .= "This creation is **private**, meaning only the owner and site administratiors can view it.";
        }
    }

    if($is_admin || $is_owner) {
        $can_edit = true;
    } else {
        $can_edit = $row2['can_edit'];
    }

    $crefile = new CreationFile();
    $file = $crefile->auth($model_id);

    $pub_id = $row2['pub_id'];
    $userid = $row2['user'];

    $views = number_format($row2['views'] ?? 0);
    $favs = number_format($row2['likes'] ?? 0);
    $replies = number_format($row2['replies'] ?? 0);

    $description_markdown = Formatter::render($row2['description']);
    $name = htmlentities($row2['name'] ?? 'Untited creation');
    $thumb = APP_URL . '/img/cre/' . $row2['id'] . strstr($row2['screenshot'], '.');
    $tags = fetch_tags($model_id) ?? [];

	$usero = User::getUser($userid);
    $user_exists = true;
    $counts = [];

    if(!isset($usero)) {
        $user_exists = false;
    } else if($usero->suspended !== false) {
        $user_exists = false;
    } else if($usero->deactive !== null) {
        $user_exists = false;
    }

    if (!isset($name) || empty($name)) {
        $name = ($row->username ?? '') . "'s creation";
    }

    $stmt = $conn2->prepare(
        "SELECT SUM(CASE WHEN userid = ? THEN 1 ELSE 0 END) AS following,
        SUM(CASE WHEN profileid = ? THEN 1 ELSE 0 END) AS followers
        FROM follow WHERE userid = ? OR profileid = ?"
    );
    $stmt->execute([$userid, $userid, $userid, $userid]);
    $row = $stmt->get_result()->fetch_assoc();
    $counts['followers'] = number_format($row['followers'] ?? 0);
    $counts['following'] = number_format($row['following'] ?? 0);
    $stmt->close();

    $stmt = $conn->prepare("SELECT COUNT(*) AS creations, SUM(likes) AS favs, SUM(views) AS views FROM model WHERE user = ? AND removed = 0");
    $stmt->execute([$userid]);
    $row = $stmt->get_result()->fetch_assoc();
    $counts['favorites'] = number_format($row['favs'] ?? 0);
    $counts['creations'] = number_format($row['creations'] ?? 0);
    $counts['views'] = number_format($row['views'] ?? 0);
    $stmt->close();
    unset($row, $stmt);

    $notifications = new Notifications($conn2);

    if(loggedin()) {
        $sql = "SELECT * FROM user_blocks WHERE userid = ? AND profileid = ? LIMIT 1";
        $stmt = $conn2->prepare($sql);
        $stmt->bind_param("ii", $userid, $id);
        $stmt->execute();
        $result4 = $stmt->get_result();
        $stmt->close();

        if ($result4->num_rows > 0) {
            if(!$is_admin) {
                http_response_code(403);
                return json_encode(["success" => false, "message" => ErrorRegistry::get('creation', 'user_blocked')]);
            } else {
                $soft_message .= "\n" . ErrorRegistry::get('creation', 'user_blocked');
            }
        }

        $find_votes = $conn->query("SELECT id FROM votes WHERE user = '$id' AND creation = '$model_id' LIMIT 1");
        if ($find_votes->num_rows > 0) {
            $voted = true;
        } else {
            $voted = false;
        }

        $is_subbed = $notifications->is_subscriber('comment', $model_id, $id) || $notifications->is_subscriber('creation_fav', $model_id, $id);
		$is_subbed_comment = $notifications->is_subscriber('comment', $model_id, $id);
		$is_subbed_fav = $notifications->is_subscriber('creation_fav', $model_id, $id);
    } else {
        $voted = false;
    }

    $soft_message = isset($soft_message) ? Formatter::render($soft_message) : null;
    http_response_code(200);
    $data = [
        'success' => true,
        'user' => [
            'exists' => $user_exists,
            'id' => $userid ?? 0,
            'name' => $usero->username ?? '[deleted]',
            'url' => APP_URL . '/ajax/profile?profile=true&actorId=' . $userid,
            'image' => $usero->profile->picture_small ?? '/img/no_image.png',
            'emailverified' => is_null($usero->verify_token),
            'google' => !is_null($usero->google_id),
            'github' => !is_null($usero->github_id),
            'admin' => $usero->admin ?? false,
            'badge' => $usero->profile->verified_badge ?? false,
            'private' => $usero->profile->private_profile ?? false,
            'stats' => $counts,
        ],
        'pub_id' => $pub_id,
        'modelid' => $model_id,
        'file' => $file,
        'description_raw' => $row2['description'],
        'description_markdown' => $description_markdown,
        'name' => $name,
        'date' => date("F j, Y, g:i a", strtotime($row2['date'])),
        'screenshot_raw' => $row2['screenshot'],
        'screenshot' => $thumb,
        'views' => $views,
        'likes' => $favs,
        'comments' => $replies,
        'tags' => $tags,
        'tags_count' => count($tags),
        'is_removed' => (bool) $row2['removed'],
        'removed_by' => $row2['removed_by'],
        'removed_at' => $row2['removed_at'],
        'is_featured' => (bool) $row2['feature'],
        'legacy' => (bool) $row2['legacy'],
        'can_edit' => $can_edit,
        'is_owner' => $is_owner,
        'voted' => $voted,
        'is_subbed' => $is_subbed ?? false,
		'is_subbed_comment' => $is_subbed_comment ?? false,
		'is_subbed_fav' => $is_subbed_fav ?? false,
        'comments_enabled' => (bool) $row2['replies_enabled'],
        'soft_message' => $soft_message,
    ];
    return json_encode($data);
}

function view_creation(int $cid) {
    $con = Database::get(DB_NAME2);

    if (!isset($_SESSION['viewed_creation_ids'])) {
        $_SESSION['viewed_creation_ids'] = [];
    }

    if (!in_array($cid, $_SESSION['viewed_creation_ids'])) {
        $view_stmt = $con->prepare("UPDATE model SET views = views + 1 WHERE id = ? AND removed = 0");
        $view_stmt->execute([$cid]);
        $_SESSION['viewed_creation_ids'][] = $cid;
    }
}

function feature_creation($cid) {
    global $current_user;
    $conn = Database::get(DB_NAME);

    if (loggedin() && $current_user->admin) {
        $stmt = $conn->prepare("SELECT id, feature FROM model WHERE id = ? AND removed = 0");
        $stmt->bind_param("i", $cid);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $feature = (bool)$row['feature'] ? true : false;
            $btn_text = (bool)$row['feature'] ? 'Feature' : 'Unfeature';

            if($feature) {
                $query = "UPDATE model SET feature = 0 WHERE id = ?";
            } else {
                $query = "UPDATE model SET feature = 1 WHERE id = ?";
            }

            $stmt2 = $conn->prepare($query);
            $stmt2->bind_param("i", $cid);

            if ($stmt2->execute()) {
                return ['success' => true, 'message' => 'Creation featured', 'text' => $btn_text];
            } else {
                return ['success' => false, 'message' => 'Failed to feature Creation'];
            }
        } else {
            return ['success' => false, 'message' => ErrorRegistry::get('creation', 'not_found')];
        }
    } else {
        return ['success' => false, 'message' => ErrorRegistry::get('auth', 'bad_auth')];
    }
}

function remove_creation($cid, $csrf) {
    global $current_user;
    $conn = Database::get(DB_NAME);

    if (hash_equals($_SESSION['csrf'], $csrf)) {
        if (loggedin() && $current_user->admin) {
            $stmt = $conn->prepare("SELECT id, removed FROM model WHERE id = ?");
            $stmt->bind_param("i", $cid);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($row = $result->fetch_assoc()) {
                if($row['removed']) {
                    $query = "UPDATE model SET removed = 0 WHERE id = ?";
                } else {
                    $query = "UPDATE model SET removed = 1 WHERE id = ?";
                }

                $stmt2 = $conn->prepare($query);
                $stmt2->bind_param("i", $cid);

                if ($stmt2->execute()) {
                    echo json_encode(['success' => 'Creation updated']);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Error deleting model listing']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'Creation not found']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'An authentication error has occured']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Oops! Your CSRF token seems to be invalid.']);
    }
    exit;
}

function creation_image($id) {
    global $current_user;

    $con = Database::get(DB_NAME2);
    $res = new stdClass();

    $stmt = $con->prepare("SELECT screenshot, removed, visibility, user FROM model WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    if (!$row) {
        $res->success = false;
        $res->http = 404;
        return $res;
    }

    $id = loggedin() ? ($current_user->id ?? false) : false;
    $is_admin = (isset($current_user->admin) && $current_user->admin === true);
    $is_owner = (loggedin() && isset($current_user) && trim($id) === trim($row['user']));

    if ($row['removed'] === 1) {
        if(!$is_admin) {
            $res->success = false;
            $res->http = 403;
            return $res;
        }
    }

    if ($row['visibility'] === 'private') {
        if (!$is_admin && !$is_owner) {
            $res->success = false;
            $res->http = 401;
            return $res;
        }
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $path = realpath($_SERVER['DOCUMENT_ROOT'] . $row['screenshot']);

    if(!file_exists($path)) {
        $res->success = false;
        $res->http = 404;
        return $res;
    }

    $mime = $finfo->file($path);

    $res->success = true;
    $res->http = 200;
    $res->mime = $mime;
    $res->path = $path;
    return $res;
}

function fetch_tags(int $cid) {
    $dbu = DB_NAME;
    $dbc = DB_NAME2;
    $con = Database::get($dbc);
    $tags = [];

    $stmt = $con->prepare("SELECT t.id, t.tag_name, u.id AS userid, u.username FROM {$dbc}.tags t LEFT JOIN {$dbc}.model_tags mt ON t.id = mt.tag_id LEFT JOIN {$dbu}.users u ON u.id = t.tag_author WHERE mt.model_id = ? AND u.deactive IS NULL");
    $stmt->execute([$cid]);
    $res = $stmt->get_result();

    while ($t = $res->fetch_assoc()) {
        $tags[] = [
            'id' => $t['id'],
            'name' => $t['tag_name'],
            'author_id' => $t['userid'] ?? null,
            'author_name' => $t['username'] ?? 'inactive',
            'author_url' => $t['userid'] ? (APP_URL . '/users/' . $t['userid']) : null,
        ];
    }

    $stmt->close();
    return $tags;
}

function fetch_comments(int $model_id, string $csrf, ?int $focus_parent = null): array {
    global $conn;
    global $conn2;
    global $current_user;

    if (empty($csrf) || !valid_csrf($csrf)) {
        return ["error" => ErrorRegistry::get('auth', 'bad_csrf')];
    }

    $model_id = (int)$model_id;
    $loggedin = loggedin();
    $id = $loggedin ? ((int)$current_user->id ?? 0) : false;
	$is_admin = $loggedin ? ((bool)$current_user->admin ?? false) : false;

	$notifications = new Notifications($conn2);
    $dbu = DB_NAME;
    $dbc = DB_NAME2;

    $cre_stmt = $conn->prepare("SELECT * FROM model WHERE id = ?");
    $cre_stmt->bind_param("i", $model_id);
    $cre_stmt->execute();
    $result = $cre_stmt->get_result();

    if ($result->num_rows === 0 && ($loggedin && $current_user->admin != true)) {
        http_response_code(404);
        return ["error" => ErrorRegistry::get('creation', 'not_found')];
    }

    if ($focus_parent) {
        $p_stmt = $conn->prepare("SELECT root_id FROM {$dbc}.comments WHERE id = ? AND model = ?");
        $p_stmt->execute([$focus_parent, $model_id]);
        $root_id = $p_stmt->get_result()->fetch_assoc()['root_id'] ?? 0;

        if (!$root_id) {
            return ["error" => ErrorRegistry::get('comment', 'not_found')];
        }

        $com_stmt = $conn->prepare(
            "SELECT c.id, u.id AS userid, u.username, u.suspended AS user_banned, u.admin AS user_admin, u.email,
                    p.verified_badge, p.private_profile, p.picture_small,
                    c.model, c.comment, c.parent, c.votes, c.is_op, c.hidden, c.date, c.edited_at
             FROM {$dbc}.comments c
             LEFT JOIN {$dbu}.users u ON c.user = u.id
             LEFT JOIN {$dbu}.user_profiles p ON c.user = p.userid
             WHERE c.model = ? AND c.root_id = ? AND u.deactive IS NULL
             ORDER BY c.id ASC"
        );
        $params = [$model_id, $root_id];
    } else {
        $com_stmt = $conn->prepare(
            "SELECT c.id, u.id AS userid, u.username, u.suspended AS user_banned, u.admin AS user_admin, u.email,
                    p.verified_badge, p.private_profile, p.picture_small,
                    c.model, c.comment, c.parent, c.votes, c.is_op, c.hidden, c.date, c.edited_at
             FROM {$dbc}.comments c
             LEFT JOIN {$dbu}.users u ON c.user = u.id
             LEFT JOIN {$dbu}.user_profiles p ON c.user = p.userid
             WHERE c.model = ? AND u.deactive IS NULL
             ORDER BY c.id ASC"
        );
        $params = [$model_id];
    }

    $com_stmt->execute($params);
    $comResult = $com_stmt->get_result();

    $rows = [];
    while ($row = $comResult->fetch_assoc()) {
        $rows[(int)$row['id']] = $row;
    }

    if (!empty($rows)) {
        $fav_ids = [];
        $blocked = [];

        if($loggedin) {
            //comment favs
            $stmtFavs = $conn->prepare("SELECT comment_id FROM comment_votes WHERE user_id = ? AND model_id = ?");
            $stmtFavs->execute([$id, $model_id]);
            $favsRes = $stmtFavs->get_result();
            while ($fav = $favsRes->fetch_assoc()) {
                $fav_ids[(int)$fav['comment_id']] = true;
            }

            //user blocks
            $stmtBlk = $conn2->prepare("SELECT userid, profileid FROM user_blocks WHERE userid = ? OR profileid = ?");
            $stmtBlk->execute([$id, $id]);
            $blkRes = $stmtBlk->get_result();
            while ($blk = $blkRes->fetch_assoc()) {
                if ((int)$blk['userid'] === $id) $blocked[(int)$blk['profileid']]['you_blocked'] = true;
                if ((int)$blk['profileid'] === $id) $blocked[(int)$blk['userid']]['they_blocked'] = true;
            }
        }
    }

    $lookup = [];
	foreach($rows as $row) {
        $error_message = null;
		$actions = [
			'reply' => false,
			'fav' => false,
			'edit' => false,
			'remove' => false,
			'report' => false,
		];

        $comment_id = $row['id'];
        $comment_votes = Numbers::format($row['votes']);
        $comment_og = htmlspecialchars($row['comment']);
        $comment_md = Formatter::render($comment_og);

		$c_user_id = (int)$row['userid'] ?? 0;

		if(loggedin()) {
			$actions = [
				'reply' => true,
				'fav' => true,
				'edit' => $id === $c_user_id ? true : false,
				'remove' => ($id === $c_user_id || $is_admin) ? true : false,
				'report' => ($id === $c_user_id && !$is_admin) ? true : false,
			];
		}

        //c_user_blablabla got annoying

        //update dec 1st 2026: i have recreated the initial problem
        $user = [
            'is_op' => $row['is_op'] ?? 0,
            'picture' => $row['picture_small'] ?? User::gravatar($row['email']),
            'banned' => $row['user_banned'] ?? false,
			'you_blocked' => $blocked[$c_user_id]['you_blocked'] ?? false,
			'they_blocked' => $blocked[$c_user_id]['they_blocked'] ?? false,
        ];

        if(!$error_message && $row['hidden']) {
            if($is_admin) {
                $actions['reply'] = false;
                $actions['fav'] = false;
            } else {
                $error_message = ErrorRegistry::get('comment', 'removed');
            }
        }

		if(!$error_message && $user['banned']) {
			// Dude. The guy that wrote that comment is fucked up bruah
            $error_message = ErrorRegistry::get('comment', 'owner_banned');
        }

        if(!$error_message && $row['private_profile'] && !User::isFollowing($c_user_id) && (trim($id) !== trim($c_user_id))) {
            $error_message = ErrorRegistry::get('comment', 'owner_private');
        }

        $date = time_ago(date('Y-m-d H:i:s', is_numeric($row['date']) ? $row['date'] : 0));
        if((bool)$row['edited_at'] !== false) {
            $edited_at = time_ago(date('Y-m-d H:i:s', is_numeric($row['edited_at']) ? $row['edited_at'] : 0));
        }

        if(!$error_message && loggedin()) {
            if ($user['you_blocked'] && $user['they_blocked']) {
                $error_message = ErrorRegistry::get('comment', 'user_blocked_blocking');

				$actions['reply'] = false;
				$actions['fav'] = false;
            } elseif ($user['you_blocked']) {
                $error_message = ErrorRegistry::get('comment', 'user_blocking');
            } elseif ($user['they_blocked']) {
                $error_message = ErrorRegistry::get('comment', 'user_blocked');

				$actions['reply'] = false;
				$actions['fav'] = false;
            }
        }

        if($error_message === null) {
            $lookup[$comment_id] = [
                'success' => true,
                'id' => $comment_id,
                'user' => [
                    'id' => $c_user_id,
                    'name' => $row['username'] ?? false,
                    'picture' => $user['picture'],
                    'admin' => $row['user_admin'] ?? false,
                    'verified' => $row['verified_badge'] ?? false,
                    'private' => $row['private_profile'] ?? false,
                    'is_op' => $user['is_op'],
                ],
                'is_hidden' => $row['hidden'],
                'parent' => $row['parent'],
                'children' => [],
                'comment_md' => !$user['they_blocked'] ? $comment_md : null,
                'comment_og' => $comment_og,
                'date' => $date,
                'edited_at' => $edited_at ?? null,
                'votes' => $comment_votes,
                'voted' => isset($fav_ids[$comment_id]),
                'conversation_subbed' => $notifications->get_subscribers('comment_reply', $comment_id),
                'actions' => $actions,
            ];
        } else {
            $lookup[$comment_id] = [
                'success' => false,
                'message' => $error_message ?? null,
                'id' => $comment_id,
                'parent' => $row['parent'],
                'children' => [],
                'conversation_subbed' => $notifications->get_subscribers('comment_reply', $comment_id),
            ];
        }
    }

    $tree = [];
    foreach ($lookup as $cid => $comment) {
        if (!$comment['parent']) {
            $tree[$cid] = &$lookup[$cid];
        } elseif (isset($lookup[$comment['parent']])) {
            $lookup[$comment['parent']]['children'][] = &$lookup[$cid];
        }
    }
    unset($comment);

    if ($focus_parent) {
        return $lookup[$focus_parent]['children'] ?? [];
    }

    $comResult->free();
    return $tree; 
}

/**
 * Finds comment by ID in threaded comment array
 */
function comment_find_by_id(array $comments, int $parent_id) : array | null {
    foreach ($comments as $comment) {
        if ($comment['id'] == $parent_id) {
            return $comment;
        }

        if (!empty($comment['children'])) {
            $found = comment_find_by_id($comment['children'], $parent_id);
            if ($found !== null) {
                return $found;
            }
        }
    }
    return null;
}

/**
 * Returns array of subscribers for comment
 */
function comment_subscribers(int $model_id) {
    global $conn2;
    $notifications = new Notifications($conn2);

    $subbed = $notifications->get_subscribers('comment', $model_id);
    $data = ['subbed' => $subbed];

    return $data;
}

function add_comment($model_id, $csrf, $comment, $parent) {
    global $current_user;

    $conn = Database::get(DB_NAME2);
    $conn2 = Database::get(DB_NAME);

    if (!valid_csrf($csrf)) {
        return ['success' => false, 'error' => ErrorRegistry::get('auth', 'bad_csrf')];
    }

    if(!loggedin() || !isset($current_user)) {
        return ['success' => false, 'error' => ErrorRegistry::get('comment', 'unauthed')];
    }

    $id = $current_user->id ?? 0;
    $root_id = null;
    $depth = 0;

    if($current_user->verify_token != NULL) {
        return ['success' => false, 'error' => ErrorRegistry::get('comment', 'unverified')];
    }

    if(!$current_user->admin) {
        $cooldown_stmt = $conn->prepare("SELECT date FROM comments WHERE user = ? AND date >= UNIX_TIMESTAMP() - 120 LIMIT 1");
        $cooldown_stmt->execute([$id]);
        $cooldown_res = $cooldown_stmt->get_result();
        $last_time = $cooldown_res->fetch_assoc()['date'] ?? null;

        if(!empty($last_time)) {
            $remaining = 120 - (time() - $last_time);
            return ['success' => false, 'error' => ErrorRegistry::get('comment', 'cooldown_active', [$remaining])];
        }
    }

    $stmt_cre = $conn->prepare("SELECT user, replies_enabled FROM model WHERE id = ? AND removed = 0");
    $stmt_cre->execute([$model_id]);
    $res = $stmt_cre->get_result();

    if($res->num_rows === 0) {
        return ['success' => false, 'error' => ErrorRegistry::get('creation', 'not_found')];
    }
    $row = $res->fetch_assoc();

    $userid = $row['user'] ?? null;

    if(!$current_user->admin && !$row['replies_enabled']) {
        return ['success' => false, 'error' => ErrorRegistry::get('creation', 'comments_disabled')];
    }

    $stmt_blocked = $conn2->prepare("SELECT * FROM user_blocks WHERE (userid = ? AND profileid = ?) OR (profileid = ? AND userid = ?)");
    $stmt_blocked->execute([$id, $userid, $id, $userid]);
    $result = $stmt_blocked->get_result();

    if($result->num_rows !== 0) {
        $row = $result->fetch_assoc();

        if($row['userid'] === $id && $row['profileid'] === $userid) {
            return ['success' => false, 'error' => ErrorRegistry::get('creation', 'user_blocked')];
        } else if($row['profileid'] === $id && $row['userid'] === $userid) {
            return ['success' => false, 'error' => ErrorRegistry::get('creation', 'user_blocking')];
        }
    }

    if(!empty($parent)) {
        $stmt_reply = $conn->prepare("SELECT user, root_id, depth FROM comments WHERE id = ? AND hidden = 0");
        $stmt_reply->execute([$parent]);
        $result = $stmt_reply->get_result();

        if($result->num_rows === 0) {
            return ['success' => false, 'error' => ErrorRegistry::get('comment', 'reply_not_found')];
        }

        $parent_row = $result->fetch_assoc();
        $c_user = $parent_row['user'];
        $root_id = $parent_row['root_id'] ?: $parent; //fallback to parent id if parent's root_id is not set
        $depth = (int)$parent_row['depth'] + 1;

        $stmt_blocked = $conn2->prepare("SELECT * FROM user_blocks WHERE (userid = ? AND profileid = ?) OR (profileid = ? AND userid = ?)");
        $stmt_blocked->execute([$id, $c_user, $id, $c_user]);
        $result = $stmt_blocked->get_result();

        if($result->num_rows !== 0) {
            $row = $result->fetch_assoc();

            if($row['userid'] === $id && $row['profileid'] === $c_user) {
                return ['success' => false, 'error' => 'You have blocked the user you are trying to reply to.'];
            } else if($row['profileid'] === $id && $row['userid'] === $c_user) {
                return ['success' => false, 'error' => 'The person you are trying to reply to has you blocked.'];
            } else {
                return ['success' => false, 'error' => 'You or the user you are replying to have blocked one or the other.'];
            }
        }
    }

    if(strlen($comment) > 500) {
        return ['success' => false, 'error' => ErrorRegistry::get('comment', 'too_long')];
    }

    if(empty($comment)) {
        return ['success' => false, 'error' => ErrorRegistry::get('comment', 'too_short')];
    }

	$date = time();
    $is_op = $id === $userid ? 1 : 0;
    $comment = Formatter::prepare($comment);

    $stmt2 = $conn->prepare("INSERT INTO comments (user, model, comment, parent, root_id, depth, date, is_op) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt2->bind_param("iisiiiii", $id, $model_id, $comment, $parent, $root_id, $depth, $date, $is_op);

    if ($stmt2->execute()) {
        $last_id = $conn->insert_id;
        $stmt2->close();

        if (empty($parent)) {
            $conn->query("UPDATE comments SET root_id = {$last_id} WHERE id = {$last_id}");
        }

        $stmtCountUpd = $conn->prepare("UPDATE model SET replies = replies + 1 WHERE id = ?");
        $stmtCountUpd->execute([$model_id]);
        $stmtCountUpd->close();

        $stmtCountGet = $conn->prepare(
            "SELECT m.replies, c.votes
            FROM model m
            INNER JOIN comments c ON c.id = ?
            WHERE m.id = ?
            AND m.removed = 0
            AND c.hidden = 0"
        );

        $stmtCountGet->execute([$last_id, $model_id]);
        $result = $stmtCountGet->get_result();
        $counts = $result->fetch_assoc();
        $reply_count = $counts['replies'] ?? 0;
        $favs_count = $counts['votes'] ?? 0; //the rare case that someone favorites a comment right after publish. it is (technically) possible.

        $notifications = new Notifications($conn2);
        $notifications->subscribe($id, 'comment', $model_id);
        $notifications->subscribe($id, 'comment_reply', $last_id);
        $notifications->notify_subscribers('comment', $model_id, $id);

        if($parent) {
            $notifications->subscribe($id, 'comment_reply', $parent);
            $notifications->notify_subscribers('comment_reply', $parent, $id);
        }

        return [
            'success' => true,
            'message' => 'Comment sent!',
            'replyCount' => $reply_count,
            'comment' => [
                'id' => $last_id,
                'text' => Formatter::render($comment),
                'text_og' => htmlspecialchars($comment),
                'parent' => $parent,
                'date' => time_ago(date('Y-m-d H:i:s', $date)),
                'favs' => $favs_count,
                'root_id' => $root_id,
                'depth' => $depth,
            ],
            'user' => [
                'id' => $id,
                'picture' => $current_user->profile->picture,
                'name' => $current_user->username ?? null,
                'admin' => $current_user->admin ?? false,
                'verified' => $current_user->profile->verified_badge ?? false,
                'private' => $current_user->profile->private_profile ?? false,
                'op' => $is_op,
            ],
        ];
    } else {
        $stmt2->close();
        return ['success' => false, 'error' => ErrorRegistry::get('comment', 'generic')];
    }
}

function edit_comment($comment_text, $comment_id, $csrf) {
    global $current_user, $conn;
    if (valid_csrf($csrf)) {
        if (loggedin() && isset($current_user)) {
            $comment_text = isset($comment_text) ? Formatter::prepare($comment_text) : null;
            $comment_id = isset($comment_id) ? $comment_id : null;

            if(!empty($comment_id) || !empty($comment_text)) {
                $stmt = $conn->prepare("SELECT id, hidden, user, model FROM comments WHERE id = ? AND hidden = 0");
                $stmt->bind_param("i", $comment_id);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($row = $result->fetch_assoc()) {
                    if(trim($row['user']) === trim($current_user->id)) {
                        $date = time();
                        $stmt2 = $conn->prepare("UPDATE comments SET comment = ?, edited_at = ? WHERE id = ?");
                        $stmt2->bind_param("ssi", $comment_text, $date, $comment_id);

                        if ($stmt2->execute()) {
                            echo json_encode([
                                'success' => true,
                                'comment' => [
                                    'text' => Formatter::render($comment_text),
                                    'text_og' => $comment_text,
                                    'edited_at' => time_ago(date('Y-m-d H:i:s', is_numeric($date) ? $date : 0)),
                                ],
                            ]);
                        } else {
                            echo json_encode(['success' => false, 'error' => ErrorRegistry::get('db', 'query_fail')]);
                        }
                    } else {
                        echo json_encode(['success' => false, 'error' => ErrorRegistry::get('auth', 'bad_auth')]);
                    }
                } else {
                    echo json_encode(['success' => false, 'error' => ErrorRegistry::get('comment', 'not_found')]);
                }
            } else {
                echo json_encode(['success' => false, 'error' => ErrorRegistry::get('comment', 'too_short')]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => ErrorRegistry::get('auth', 'unauthed')]);
        }
    } else {
        echo json_encode(['success' => false, 'error' => ErrorRegistry::get('auth', 'bad_csrf')]);
    }
    exit;
}

function preview_comment($comment_text, $csrf) {
    global $current_user;
    if (valid_csrf($csrf)) {
        if (loggedin() && isset($current_user)) {
            $comment_text = isset($comment_text) ? Formatter::prepare($comment_text) : null;

            if(!empty($comment_text)) {
                echo json_encode([
                    'success' => true,
                    'comment' => [
                        'text' => Formatter::render($comment_text),
                        'edited_at' => 'Now',
                        'favs' => 1,
                    ],
                    'user' => [
                        'id' => $current_user->id,
                        'url' => '/@' . urlencode($current_user->username),
                        'name' => $current_user->username,
                        'picture' => $current_user->profile->picture,
                        'admin' => $current_user->admin,
                    ],
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => ErrorRegistry::get('comment', 'too_short')]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => ErrorRegistry::get('auth', 'unauthed')]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => ErrorRegistry::get('auth', 'bad_csrf')]);
    }
    exit;
}

/**
 * Class to hold creationFile.php ajax logic
 * 
 * The creationFiles should respect user privacy (toggling open in Modeler off).
 * 
 * However, the Creation should still be able to be viewed in the Viewer. That's why we create an "auth token" that basically acts as a dummy CSRF token.
 * 
 * Without one provided, the edit setting of the Creation is respected. With one (& assuming that token is valid) we are allowed to view the Creation JSON file anyway, regardless of the edit setting.
 */
class CreationFile {
    public int $creId;
    public string $authToken;
    public string $URL;

    public function auth(int $creId) : object
    {
        $auth = bin2hex(random_bytes(32));

        $this->authToken = $auth;
        $this->creId = $creId;
        $this->URL = APP_URL . "/ajax/creationFile?queryFile=true&id={$creId}&auth={$auth}";

        $_SESSION['viewer'][$creId]['auth'] = $auth;
        $_SESSION['viewer'][$creId]['creId'] = $creId;

        return $this;
    }

    public function queryFile(int $model_id, ?string $userAuthToken = null, ?string $realAuthToken = null) : array
    {
        global $current_user;

        $dbu = DB_NAME;
        $dbc = DB_NAME2;
        $conn = Database::get($dbc);

        $public_edit = (isset($userAuthToken, $realAuthToken) && hash_equals($realAuthToken, $userAuthToken)) ? true : false;

        $stmt = $conn->prepare
        ("SELECT m.model, m.name, m.description, m.can_edit, m.visibility, m.removed, m.legacy, u.id AS user_id, u.username, p.picture AS user_pic
        FROM {$dbc}.model m
        LEFT JOIN {$dbu}.users u ON u.id = m.user AND u.deactive IS NULL
        LEFT JOIN {$dbu}.user_profiles p ON p.userid = m.user
        WHERE m.id = ?");

        $stmt->execute([$model_id]);
        $row = $stmt->get_result()->fetch_assoc();
        $is_admin = (isset($current_user->admin) && $current_user->admin === true);

        if (!$row || ($row['removed'] && !$is_admin)) {
            http_response_code(404);
            return ["success" => false, "message" => ErrorRegistry::get('creation', 'not_found')];
        }

        $is_owner = (isset($current_user->id) && trim($current_user->id) === trim($row['user_id']));

        if ($row['visibility'] === 'private' && !$is_admin && !$is_owner) {
            http_response_code(404);
            return ["success" => false, "message" => ErrorRegistry::get('creation_file', 'cannot_edit')];
        }

        if(!$row['can_edit'] && !$public_edit && !$is_admin && !$is_owner) {
            http_response_code(401);
            return ["success" => false, "message" => ErrorRegistry::get('creation_file', 'cannot_edit')];
        }

        $file_path = '../' . $row['model'];

        if(!file_exists($file_path)) {
            http_response_code(404);
            return ["success" => false, "message" => ErrorRegistry::get('creation_file', 'not_found')];
        }

        $raw_array = @json_decode(file_get_contents($file_path), true);
        if($raw_array === false) {
            http_response_code(500);
            return ["success" => false, "message" => ErrorRegistry::get('creation', 'format_invalid')];
        }

        // white people be like yeah i don't update my servers json i just do it when requested
        if(isset($raw_array['metadata'])) {
            $raw_array['metadata']['generator'] = "Gr8Brik PHP server";
            $raw_array['metadata']['name'] = $row['name'] ?? null;
            $raw_array['metadata']['description'] = $row['description'] ?? null;
            $raw_array['metadata']['tags'] = fetch_tags($model_id);
        }

        $raw_array['success'] = true;
        $raw_array['is_legacy'] = $row['legacy'];
        $raw_array['user'] = [
            'id' => $row['user_id'],
            'name' => $row['username'],
            'url' => APP_URL . '/users/' . $row['user_id'],
            'image' => $row['user_pic'],
        ];
        return $raw_array;
    }
}
?>