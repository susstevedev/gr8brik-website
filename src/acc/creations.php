<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/notifications.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/numbers.php';

if (!loggedin() || !isset($current_user)) {
    header('Location:login.php');
    exit;
}

$conn2 = Database::get(DB_NAME2);
$conn = Database::get(DB_NAME);

if(isset($_GET['my_creations']) && isset($_GET['page'])) {
    $page = $_GET['page'] ?: 1;
    $limit = 9;
    $offset = ($page - 1) * $limit;

	if(!loggedin()) {
		echo json_encode(['success' => false, 'code' => 'NO_LOGIN']);
		exit;
	}

    $stmt = $conn2->prepare("SELECT * FROM model WHERE user = ? ORDER BY date DESC LIMIT {$limit} OFFSET {$offset}");
    $stmt->bind_param('i', $current_user->id);
    $stmt->execute();
    $result = $stmt->get_result();
    $creations = null;

	if($page <= 1 && $result->num_rows === 0) {
		echo json_encode(['success' => false, 'code' => 'ACC_NO_CREATIONS']);
		exit;
	}

    while ($row = $result->fetch_assoc()) {
        $model_id = $row['id'];

        $name = htmlspecialchars(substr($row['name'] ?: 'Untited Creation', 0, 30));
        if (strlen($row['name']) >= 30) {
            $name .= '...';
        }

        $thumb = APP_URL . '/img/cre/' . $row['id'] . strstr($row['screenshot'], '.');

        $creations[] = [
            'model_id' => $row['id'],
            'title' => $name,
            'views' => Numbers::format($row['views']),
            'likes' => Numbers::format($row['likes']),
            'size' => Numbers::filesize($row['size']),
            'thumb' => $thumb ?: '/img/no_image.png',
            'comments' => Numbers::format($row['replies']),
            'date' => time_ago($row['date']),
            'is_removed' => (bool)$row['removed'],
        ];
    }

    echo json_encode(['success' => true, 'creations' => $creations]);
    exit;
}

if(isset($_GET['get_creation']) && isset($_GET['id'])) {
    $model_id = $_GET['id'];

	if(!loggedin()) {
		echo json_encode(['success' => false, 'code' => 'NO_LOGIN']);
		exit;
	}

    $stmt = $conn2->prepare('SELECT * FROM model WHERE user = ? AND id = ?');
    $stmt->bind_param('ii', $current_user->id, $model_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $creation = null;

    if($result->num_rows === 0) {
        echo json_encode(['success' => false, 'code' => 'CREATION_404']);
        exit;
    }

    $row = $result->fetch_assoc();
    $stmt->close();

    $name = htmlspecialchars($row['name'] ?: 'Untited Creation');
    $thumb = APP_URL . '/img/cre/' . $row['id'] . strstr($row['screenshot'], '.');
    $tags = [];

    $stmt = $conn2->prepare("SELECT t.tag_name FROM tags t LEFT JOIN model_tags mt ON t.id = mt.tag_id WHERE mt.model_id = ?");
    $stmt->execute([$model_id]);
    $res = $stmt->get_result();

    while ($t = $res->fetch_assoc()) {
        $tags[] = $t['tag_name'];
    }
    $stmt->close();

    $creation = [
        'model_id' => $row['id'],
        'title' => $name,
        'description' => $row['description'],
        'thumb' => $thumb ?: '/img/no_image.png',
        'date' => time_ago($row['date']),
        'modeler_url' => '/modeler?build_id=' . $row['id'],
        'viewer_url' => '/build/' . $row['id'],
        'visibility' => $row['visibility'],
        'legacy' => (bool)$row['legacy'],
        'is_removed' => (bool)$row['removed'],
        'can_edit' => (bool)$row['can_edit'],
        'comments_enabled' => (bool)$row['replies_enabled'],
        'tags' => $tags,
    ];

    echo json_encode(['success' => true, 'creation' => $creation]);
    exit;
}

if (isset($_POST['edit']) && isset($_POST['id'])) {
    if(!loggedin()) {
        echo json_encode(['success' => false, 'code' => 'NO_LOGIN']);
    }

    $model_id = (int)$_POST['id'];

    $stmt_find = $conn2->prepare('SELECT id, name, legacy FROM model WHERE user = ? AND id = ? AND removed = 0');
    $stmt_find->bind_param('ii', $current_user->id, $model_id);
    $stmt_find->execute();
    $result = $stmt_find->get_result();

    if($result->num_rows === 0) {
        echo json_encode(['success' => false, 'code' => 'CREATION_404']);
        exit;
    }

    $data = $result->fetch_assoc();
    $name = $_POST['title'];
    $about = $_POST['description'];
    $visibility = $_POST['visibility'];
    $editior = filter_var($_POST['can_edit'], FILTER_VALIDATE_BOOLEAN);
    $replies_enabled = filter_var($_POST['comments_enabled'], FILTER_VALIDATE_BOOLEAN);
    $tags = $_POST['tags'] ?? [];

    if((bool)$data['legacy'] === true) {
        $name = $data['name'];
        $editior = false;
    }

    $stmt = $conn2->prepare("UPDATE model SET name = ?, description = ?, visibility = ?, can_edit = ?, replies_enabled = ? WHERE id = ? AND user = ? AND removed = 0");
    $stmt->bind_param("sssiiii", $name, $about, $visibility, $editior, $replies_enabled, $model_id, $current_user->id);
    $result = $stmt->execute();

    if ($result) {
        $delete_links = $conn2->prepare("DELETE FROM model_tags WHERE model_id = ?");
        $delete_links->execute([$model_id]);

        $check_tag = $conn2->prepare("SELECT id FROM tags WHERE tag_name = ? LIMIT 1");
        $create_tag = $conn2->prepare("INSERT IGNORE INTO tags (tag_name, tag_author) VALUES (?, ?)");
        $get_tag = $conn2->prepare("SELECT id FROM tags WHERE tag_name = ? LIMIT 1");
        $link_tag = $conn2->prepare("INSERT IGNORE INTO model_tags (model_id, tag_id) VALUES (?, ?)");

        foreach ($tags as $tagName) {
            if (empty($tagName)) {
                continue;
            }

            $cleanTag = preg_replace('/[^A-Za-z0-9]/', '', trim(strtolower($tagName)));

            $check_tag->execute([$cleanTag]);
            $res = $check_tag->get_result();
            $check_row = $res->fetch_assoc();

            if(empty($check_row['id'])) {
                $create_tag->execute([$cleanTag, $current_user->id]);

                $get_tag->execute([$cleanTag]);
                $res = $get_tag->get_result();

                $tagId = $res->fetch_assoc()['id'];
            } else {
                $tagId = $check_row['id'];
            }

            $link_tag->execute([$model_id, $tagId]);
        }

        $conn2->query("DELETE FROM tags WHERE id NOT IN (SELECT DISTINCT tag_id FROM model_tags)");
        $conn2->query("DELETE FROM model_tags WHERE model_id NOT IN (SELECT DISTINCT id FROM model)");

        echo json_encode(['success' => true, 'message' => 'Creation updated']);
        exit;
    } else {
        echo json_encode(['success' => false, 'code' => 'EDIT_GENERIC']);
        exit;
    }
}

if (isset($_POST['delete']) && isset($_POST['id'])) {
    header('Content-Type: application/json');
    $model_id = (int)$_POST['id'];

    if ($_SESSION['csrf'] === $_POST['csrf_token']) {
        if (loggedin()) {
            $stmt = $conn2->prepare('SELECT * FROM model WHERE user = ? AND id = ? AND removed = 0');
            $stmt->bind_param('ii', $current_user->id, $model_id);
            $stmt->execute();
            $result = $stmt->get_result();

            if($result->num_rows === 0) {
                echo json_encode(['success' => false, 'error' => 'Creation not found']);
                exit;
            }

            $data = $result->fetch_assoc();

            if(trim($current_user->id) === trim($data['user']) || $current_user->admin === true) {
                $modelFile = basename($data['model']);
                $screenshotFile = basename($data['screenshot']);

                if (file_exists($modelFile)) {
                    @unlink($modelFile);
                }

                if (file_exists($screenshotFile)) {
                    @unlink($screenshotFile);
                }

                $stmt2 = $conn2->prepare("DELETE FROM model WHERE id = ?");
                $stmt2->bind_param("i", $model_id);

                if ($stmt2->execute()) {
                    $stmtVotes = $conn2->prepare("DELETE FROM votes WHERE creation = ?");
                    $stmtVotes->bind_param("i", $model_id);
                    $stmtVotes->execute();

                    $stmtComments = $conn2->prepare("DELETE FROM comments WHERE model = ?");
                    $stmtComments->bind_param("i", $model_id);
                    $stmtComments->execute();

                    $stmtCommentFavs = $conn2->prepare("DELETE FROM comment_votes WHERE model_id = ?");
                    $stmtCommentFavs->bind_param("i", $model_id);
                    $stmtCommentFavs->execute();

                    $stmtTags = $conn2->prepare("DELETE FROM model_tags WHERE model_id = ?");
                    $stmtTags->bind_param("i", $model_id);
                    $stmtTags->execute();

                    $notifications = new Notifications($conn);
                    $notifications->remove_all_subscribers('comment', $model_id);
                    $notifications->remove_all_subscribers('creation_fav', $model_id);

                    echo json_encode(['success' => 'Creation deleted']);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Error deleting model listing']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'An authentication error has occured']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Not logged in']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Oops! Your CSRF token seems to be invalid.']);
    }
    exit;
}
?>

<?php
    $pageTitle = 'My Creations';
    $pageDesc = 'View a list of your creations';
    $pageCanonical = APP_URL . '/acc/creations/';
    $pageScripts = ['/lib/user_library.js'];

    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';
    include '../navbar.php';
    include 'panel.php';

    $stmt = $conn->prepare("SELECT COALESCE(SUM(size), 0) AS total_used FROM model WHERE user = ?");
    $stmt->execute([$id]);
    $result = $stmt->get_result();
    $total = (int)$result->fetch_assoc()['total_used'] ?? 0;
    $stmt->close();

    $storage_percent = ceil(($total / MODEL_STORAGE_LIMIT) * 100);
?>

    <span data-testid="gr8-my-creations-text-sorted-sb">
        <p data-testid="gr8-my-creations-text-sorted-sb--text">Creations are sorted by newest by default.</p>
    </span>

    <span data-testid="gr8-storage-info-sb">
        <h4 data-testid="gr8-storage-info-sb--subtext">Storage</h4>
        <p data-testid="gr8-storage-info-sb--info"><?= Numbers::filesize($total) ?> of <?= Numbers::filesize(MODEL_STORAGE_LIMIT) ?></p>

        <div data-testid="gr8-storage-gauge">
            <progress value="<?= $storage_percent ?>" max="100"><?= $storage_percent ?></progress>
        </div>
    </span>

    <span data-testid="gr8-my-creations-text-sb">
        <h4 data-testid="gr8-my-creations-text-sb--text">My Creations</h4>
    </span>

    <div id="creationstab" class="w3-row-padding">
        <template id="gr8-creation-template">
            <div class="w3-col l4 m6 s12 w3-margin-bottom">
                <div class="gr8-theme creation creation-card w3-card-2 w3-light-grey w3-padding w3-round">
                    <div class="creation-link">
                        <img src="" loading="lazy" class="cre-image w3-card-2 w3-round w3-border w3-border-light-grey w3-grey creation-thumbnail">
                        <h4 class="creation-title"></h4>
                    </div>
                    <div class="creation-meta">
                        <span class="meta-author">
                            By <?= $current_user->username ?>, <span></span>
                        </span>

                        <div class="meta-stats">
                            <span class="views"><i class="fa fa-eye"></i> </span> •
                            <span class="favs"><i class="fa fa-star"></i> </span> •
                            <span class="comments"><i class="fa fa-comments"></i> </span>
                            <span class="size w3-right"></span>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div><br />

    <template id="gr8-edit-template">
        <div class="w3-modal editingbox" style="display:block;">
            <div class="w3-modal-content w3-margin-bottom w3-card-2" style="max-width:600px">

                <header class="w3-container w3-blue">
                    <span onclick="$('.editingbox').remove()" class="w3-button w3-display-topright w3-large w3-hover-red">&times;</span>
                    <h3>Edit Creation</h3>
                    <h4 id="legacy-warning" class="w3-card-2 w3-yellow w3-panel w3-round w3-hide">This creation is <b>legacy</b>, meaning it cannot be viewed in the viewer or edited in the modeler.</h4>
                    <h4 id="deleted-warning" class="w3-card-2 w3-yellow w3-panel w3-round w3-hide">This creation has been removed by an admin. It cannot be viewed or edited and is treated as deleted.</h4>
                </header>

                <form id="edit-creation-form" class="creation-card w3-container w3-padding-16 w3-light-grey">
                    <p>
                        <img src="" alt="" title="" class="creation-thumbnail">
                    </p>

                    <p>
                        <label class="w3-text-blue"><b>Name</b></label>
                        <textarea name="title" id="title" class="w3-input w3-border w3-round" rows="1"></textarea>
                    </p>

                    <p>
                        <label class="w3-text-blue"><b>Description</b></label>
                        <textarea name="about" id="about" class="w3-input w3-border w3-round" rows="3"></textarea>
                    </p>

                    <p>
                        <label class="w3-text-blue"><b>Visibility</b></label>
                        <select name="visibility" id="visibility" class="w3-select w3-border w3-round">
                            <option value="public">Public</option>
                            <option value="unlisted">Unlisted</option>
                            <option value="private">Private</option>
                        </select>
                    </p>

                    <p>
                        <input type="checkbox" id="can_edit" name="can_edit">
                        <label for="can_edit"> Let other users open this Creation in the Modeler</label><br>
                    </p>

                    <p>
                        <input type="checkbox" id="comments_enabled" name="comments_enabled">
                        <label for="comments_enabled"> Allow other users to leave comments on this Creation</label><br>
                    </p>

                    <div id="tag-container" class="w3-round w3-padding w3-border w3-border-grey">
                        <div id="tag-pills" style="display: inline;"></div>
                        <input type="text" class="w3-border-none" id="tag-input" placeholder="Add a tag...">
                    </div>

                    <input type="hidden" name="tags" id="hidden-tags">

                    <p>
                        <label class="w3-text-blue"><b>Links</b></label><br />
                        <a id="modeler-open" href="">Edit in modeler</a><br />
                        <a id="viewer-open" href="">View public page</a>
                    </p>

                    <div class="w3-padding-16">
                        <span class="w3-left">
                            <button type="submit" name="edit-delete" id="edit-delete" class="w3-button w3-red w3-round">Delete</button>
                        </span>

                        <span class="w3-right">
                            <button type="button" onclick="$('.editingbox').remove()" class="w3-button w3-red w3-round">Cancel</button>
                            <button type="submit" name="edit-confirm" id="edit-confirm" class="w3-button w3-blue w3-round">Update</button>
                        </span>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <button id="foward-button" class="w3-btn w3-large w3-block w3-light-grey w3-border">LOAD MORE</button><br /><br />

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php' ?>