<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/forum.php';
require_once $_SERVER['DOCUMENT_ROOT'] . "/const/toMarkdown.php";
require_once $_SERVER['DOCUMENT_ROOT'] . "/const/utils/time.php";

if (loggedin()) {
    $id = $current_user->id ?? 0;
}

$conn = Database::get(DB_NAME3);
$conn2 = Database::get(DB_NAME);
$forumo = new AnotherForumRefactor($conn, $conn2);

$post_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$cat_slug = isset($_GET['cat']) ? $_GET['cat'] : 'general';
$post_row = $forumo->get($post_id, $cat_slug);

if(isset($post_row['success']) && $post_row['success'] === true) {
	$title = $post_row['title'] ?? 'Unnamed Topic';
	$userid = $post_row['user']['id'] ?? 0;
	$username = $post_row['user']['name'] ?? '[deleted]';
	$date = $post_row['date'] ?? 0;
	$views = $post_row['views'] ?? 0;
	$category_name = $post_row['category']['name'] ?? null;
	$category_slug = $post_row['category']['slug'] ?? null;

	if (isset($_POST['comment_edit'])) {
		header('Content-Type: Application/JSON');

		if ($conn->connect_error) {
			exit("Database connection failed.");
		}

		$commentid = (int)$_POST['commentid'];
		if (!isset($commentid)) {
			echo json_encode(['success' => false, 'message' => 'Invalid message ID.']);
			exit;
		}

		$content = $_POST['content'];
		if (!isset($content)) {
			echo json_encode(['success' => false, 'message' => 'Message shall contain text.']);
			exit;
		}

		$sql = "SELECT userid FROM forum_posts WHERE id = ? AND is_removed = 0 LIMIT 1";
		$stmt = $conn->prepare($sql);
		$stmt->bind_param("i", $commentid);
		$stmt->execute();
		$result = $stmt->get_result();
		$mrow = $result->fetch_assoc();
		$stmt->close();

		if (!$mrow) {
			echo json_encode(['success' => false, 'message' => 'Message with that ID does not exist.']);
			exit;
		}

		if (!loggedin()) {
			echo json_encode(['success' => false, 'message' => 'You are not logged in.']);
			exit;
		}

		if ((int)$mrow['userid'] !== (int)$id) {
			echo json_encode(['success' => false, 'message' => 'You are not allowed to edit this message.']);
			exit;
		}

		$date = date('Y-m-d H:i:s', time());
		$edit_sql = "UPDATE forum_posts SET content = ?, edited = ? WHERE id = ? LIMIT 1";
		$edit_stmt = $conn->prepare($edit_sql);
		$edit_stmt->bind_param("ssi", $content, $date, $commentid);
		$edit_result = $edit_stmt->execute();
		$edit_stmt->close();

		if ($edit_result) {
			echo json_encode(['success' => true]);
			exit;
		}
	}

	if (isset($_POST['comment_delete'])) {
		if ($conn->connect_error) {
			exit("Database connection failed.");
		}

		$commentid = (int)$_POST['commentid'];
		if (!isset($commentid)) {
			echo json_encode(['success' => false, 'message' => 'Invalid message ID.']);
			exit;
		}

		$sql = "SELECT userid FROM forum_posts WHERE id = ? AND is_removed != 0 LIMIT 1";
		$stmt = $conn->prepare($sql);
		$stmt->bind_param("i", $commentid);
		$stmt->execute();
		$result = $stmt->get_result();
		$mrow = $result->fetch_assoc();
		$stmt->close();

		if (!$mrow) {
			echo json_encode(['success' => false, 'message' => 'Message with that ID does not exist.']);
			exit;
		}

		if (!loggedin() || !isset($current_user)) {
			echo json_encode(['success' => false, 'message' => 'You are not logged in.']);
			exit;
		}

		if (!$current_user->admin || (int)$mrow['userid'] !== (int)$id) {
			echo json_encode(['success' => false, 'message' => 'You are not allowed to delete this message.']);
			exit;
		}

		$delete_stmt = $conn->prepare("UPDATE forum_posts SET is_removed = 1 WHERE id = ? LIMIT 1");
		$delete_stmt->bind_param("i", $commentid);
		$delete_result = $delete_stmt->execute();
		$delete_stmt->close();

		if ($delete_result) {
			echo json_encode(['success' => true]);
			exit;
		}
	}

	if (isset($_POST['comment'])) {
		header('Content-Type: application/json');

		$comment = isset($_POST['commentbox']) ? $_POST['commentbox'] : null;
		$threadId = isset($_POST['threadId']) ? $_POST['threadId'] : null;

		if ($threadId === null) {
			http_response_code(400);
			echo json_encode(['success' => false]);
			exit;
		}

		if ($comment === "" || $comment === null) {
			echo json_encode(['success' => false, 'message' => 'Message shall contain text.']);
			exit;
		}

		$stmt = $conn->prepare("SELECT 1 FROM forum_posts WHERE id = ? LIMIT 1");
		$stmt->bind_param("i", $threadId);
		$stmt->execute();
		$result = $stmt->get_result();
		$stmt->close();

		if ($result->num_rows === 0) {
			echo json_encode(['success' => false, 'message' => 'Message with that ID does not exist.']);
			exit;
		}

		if (!loggedin()) {
			echo json_encode(['success' => false, 'message' => 'You are not logged in.']);
			exit;
		}

		$sql = "INSERT INTO forum_posts (userid, thread, content, created) VALUES (?, ?, ?, NOW())";
		$stmt2 = $conn->prepare($sql);
		$stmt2->bind_param("iis", $id, $threadId, $comment);

		if (!$stmt2->execute()) {
			echo json_encode(['success' => false, 'message' => 'An error has occured. Please try again later.']);
			exit;
		}

		$reply_id = $conn->insert_id;
		$stmt2->close();

		$page = isset($_GET['p']) ? (int)$_GET['p'] : 1;
		$offset = ($page - 1) * 10;
		$count_result = $conn->query("SELECT COUNT(*) as reply_count FROM forum_posts WHERE thread = '$threadId'");
		$reply_count = $count_result->fetch_assoc()['reply_count'];
		$total_pages = ceil($reply_count / 10);

		$stmt3 = $conn->prepare("UPDATE forum_threads SET last_active = NOW(), page = ?, posted_by = ? WHERE id = ?");
		$stmt3->bind_param("iii", $total_pages, $id, $threadId);

		$notifications = new Notifications($conn2);
		$notifications->subscribe($id, 'forum_reply', $threadId);
		$notifications->notify_subscribers('forum_reply', $threadId, $id);

		$stmt3->close();

		echo json_encode(['success' => true, 'id' => $reply_id ?? null]);
		exit;
	}
} else {
	if(http_response_code() === 404) {
		echo file_get_contents('../lib/static/404.html');
		exit;
	}
}

$pageTitle = $title ?? 'Community forums';
$pageDesc = 'Talk on the Gr8Brik community forums';
$pageCanonical = APP_URL . '/topic/' . ($post_id ?? null);
$pageScripts = ['/lib/forum.js'];

require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';
?>

<script type="text/javascript">
    window.threadID = <?php echo $post_id ?>;
</script>

<?php
    include $_SERVER['DOCUMENT_ROOT'] . '/navbar.php';

    $page = isset($_GET['p']) ? (int)$_GET['p'] : 1;
    $page = $page < 1 ? 1 : (int)$page;
    $limit = 10;
    $offset = ($page - 1) * $limit;

	$counts = $forumo->threadReplyCount($post_id);
	$reply_count = $counts['replies'];
	$total_pages = $counts['total_pages'];

    $randomWord = RandomWord();
?>

    <?php if (isset($post_row['error'])) : ?>
        <div class="message w3-padding w3-round w3-red"><?= $post_row['error'] ?></div><br /><br />
        <?php exit; ?>
    <?php endif; ?>

    <div class='gr8-theme w3-container w3-light-grey w3-card-4 w3-round-small'>
        <h2><?= $title ?></h2>
        <h4>By <a href='/@<?= urlencode($username) ?>'><?= $username ?></a> on <?= $date ?>. <?= $views ?> total views.</h4>
        <h4><?= $reply_count ?> replies, <?= $total_pages ?> pages, on page <?= $page ?>, in <a href="/com/<?= $category_slug ?>"><?= $category_name ?></a></h4>
    </div><br />

    <?php
		$replies = $forumo->threadReplies($post_id, $page);

		if (!empty($replies)) {
			foreach($replies as $id => $row) {
				$c_user = $row['userid'] ?? null;
				$c_username = $row['username'];
				$isAdmin = $row['user_admin'];
				$hasBadge = $row['verify_badge'];
				$isPrivate = $row['is_private'];
				$pfp = $row['profile_picture'];

				if($row['success'] !== false) {
    		?>

			<div id="comment-<?php echo $row['id'] ?>" class="reply w3-row" style="display:flex;width:100%;">
				<div class="gr8-theme w3-card-2 w3-light-grey w3-padding-small w3-round-small w3-margin-right w3-col m3 l3">
					<img id="pfp" class="w3-round w3-border w3-border-grey" src="<?php echo $pfp ?>"><br />
					<a href="/@<?php echo urlencode($c_username) ?>">
						<span class="<?php echo $isAdmin ? "w3-text-red" : null ?>" style="text-overflow: ellipsis;">
							<?php echo $c_username ?>
							<span class="badges">
								<?php echo $hasBadge ? "<i class='fa fa-check-circle' title='This user has been verified as offical & trusted.' aria-hidden='true'></i>" : null ?>
								<?php echo $isPrivate ? "<i class='fa fa-lock' title='This profile has been privated. You can only view public contibutions if they follow you, or you follow them.' aria-hidden='true'></i>" : null ?>
							</span>
						</span>
					</a>
					<br />
					<time title="<?php echo $row['date'] ?>" datetime="<?php echo $row['date'] ?>">Posted <?php echo time_ago($row['date']) ?></time><br />
					<?php if(!empty($row['edited'])) { ?>
						<time title="<?php echo $row['edited'] ?>" datetime="<?php echo $row['edited'] ?>">Edited <?php echo time_ago($row['edited']) ?></time><br />
					<?php } ?>
					<span><?php echo $row['user_reply_count'] ?> total posts</span>
				</div>

				<div class="gr8-theme w3-display-container w3-card-2 w3-light-grey w3-padding-small w3-round-small w3-col m9 l9">
					<pre class="comment-text"><?php echo $row['content_formatted'] ?></pre><br />
					<form class="edit w3-hide">
						<textarea class="edit-textarea"><?php echo $row['content'] ?></textarea><br />
						<button class="save-btn w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo">Save</button>
						<button class="cancel-btn w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey">Cancel</button>
					</form>
					<span class="w3-display-bottomleft">
						<?php
						if (loggedin() && isset($current_user)) {
							if ($row['can_modify']) {
								?>
								<div class="delete gr8-theme w3-hide w3-card-2 w3-light-grey w3-round-small w3-padding-small w3-margin-bottom w3-border w3-border-grey">
									<p>Are you sure you want to delete this reply?</p>
									<button class="confirm-delete-btn w3-btn w3-red w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-pink" data-id="<?php echo $row['id'] ?>">Yes</button>
									<button class="cancel-delete-btn w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey">Cancel</button>
								</div>
								<button class="delete-btn w3-btn w3-red w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-pink" data-id="<?php echo $row['id'] ?>"><i class="fa fa-trash" aria-hidden="true"></i></button>
								<button class="edit-btn w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo" data-id="<?php echo $row['id'] ?>"><i class="fa fa-pencil" aria-hidden="true"></i></button>
							<?php
							}
						}
						?>
					</span>
				</div>
			</div><br />

        <?php
				}
			}
		?>
			<a class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo" href="/com/<?= $cat_slug ?>/<?= $post_id ?>/<?= $page - 1 ?>">Back</a>
			<a class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo" href="/com/<?= $cat_slug ?>/<?= $post_id ?>/<?= $page + 1 ?>">Next</a>
	<?php } else { ?>
		<p>No replies yet.</p><br />
		<a class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo" href="/com/<?= $cat_slug ?>/<?= $post_id ?>/<?= $page - 1 ?>">Back</a>
	<?php } ?>

    <hr />

    <?php if ($post_row['is_locked']) : ?>
        <b id='commentboxcontainer'>This conversation is locked. New replies cannot be posted.</b><br />
	<?php elseif (loggedin()) : ?>
		<a href='#commentboxcontainer'>permalink to replybox</a><br />
		<form id='commentboxcontainer' method='post' action=''>
			<input type="hidden" name="comment" value="true" />
			<input type="hidden" name="threadId" value="<?= $post_id ?>" />
			<textarea name='commentbox' placeholder='<?php echo $randomWord->Display ?>' rows='4' cols='50'></textarea><br />
		</form>

		<button id="post-reply" name='comment' class='w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo'>
			<span id="post-reply-text"><i class="fa fa-comment-o" aria-hidden="true"></i> Reply</span>
		</button>

		<button id="attach-image" class="w3-btn w3-white w3-hover-opacity w3-round-small w3-border w3-border-grey">
			<span id="attach-image-btn-text"><i class="fa fa-image" aria-hidden="true"></i> Attach image</span>
		</button>
		<br />

		<form id="attach-upload" method="post" action="">
			<input type="file" name="imagefile" id="imagefile">
		</form>
	<?php else : ?>
		<b id='commentboxcontainer'>Please <a href='../acc/login'>login</a> to post a reply.</b><br />
	<?php endif; ?>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php' ?>