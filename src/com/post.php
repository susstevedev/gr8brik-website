<?php
	require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/mysql.php';
	require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
	require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/notifications.php';
	require_once $_SERVER['DOCUMENT_ROOT'] . '/const/forum.php';

	$conn = Database::get(DB_NAME3);
	$conn2 = Database::get(DB_NAME);
	$forumo = new AnotherForumRefactor($conn, $conn2);

	if(isset($_POST['createTopic'])) {
		$title = $_POST['title'] ?? '';
		$body = $_POST['description'] ?? '';
		$categorySlug = $_POST['category'] ?? '';

		$res = $forumo->createThread($title, $body, $categorySlug);

		if($res->success && $res->message) {
			echo json_encode([
				"success" => true,
				"message" => $res->message,
				"topic" => [
					"id" => $res->topicId,
					"url" => $res->url,
				],
			]);
			exit;
		} else {
			echo json_encode(['success' => false, 'message' => $res->message ?? 'Something went wrong']);
			exit;
		}
	}

    $pageTitle = "Create a Topic";
	$pageDesc = "Create a new Topic in the community forums";
	$pageCanonical = '/com/post';
	$pageScripts = ['/lib/forum.js'];

	require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';
	include '../navbar.php';
?>
    <div class="w3-center">
		<h2>Create a new Topic</h2>

		<?php if(loggedin()) : ?>
			<form method="post" action="">
				<?php
					$title = isset($_POST['title']) ? $_POST['title'] : "";
					$description = isset($_POST['description']) ? $_POST['description'] : "";
				?>

				<p>Create a new Topic in the community forums</p>

				<p>
					<label for="title">Title</label><br />
					<input type="text" name="title" placeholder="Title" value="<?php echo $title ?>" size="50" min="1" max="50" required />
				</p>

				<p>
					<label for="description">Post body</label><br />
					<textarea name="description" rows="4" cols="50" placeholder="Post body" min="1" max="1000" required><?php echo $description ?></textarea>
				</p>

				<p>
					<label for="category">Category</label><br />
					<select name="category" title="pick a category"> 
						<?php foreach($forumo->getAllCategories() as $id => $row) { ?>
							<option value="<?= $row["slug"] ?>"><?= $row["name"] ?> (<?= $id ?>)</option> 
						<?php } ?>
					</select>
				</p>

				<p>
					<button class="w3-btn w3-white w3-hover-opacity w3-round-small w3-border w3-border-grey" onclick="history.go(-1)">Back</button>
					<input id="create-topic" type="submit" value="Post topic" name="createTopic" class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo" />
				</p>
			</form>
		<?php else : ?>
			<p>Please <a href="/acc/login">login</a> to create a new topic!</p>
		<?php endif; ?>
    </div><br /><br />

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php';?>