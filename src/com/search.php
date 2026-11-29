<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';

?>
<?php
	$pageTitle = urldecode($_GET['q']) . ' in Community forums';
	$pageDesc = 'Talk on the Gr8Brik community forums';
	$pageCanonical = '/com/search?q=' . urlencode($_GET['q']);
	$pageScripts = ['/lib/forum.js'];

	require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';
    include $_SERVER['DOCUMENT_ROOT'] . '/navbar.php';

?>
    <div class="w3-center">
		<input class="w3-input w3-border w3-threequarter" value="<?php if (isset($_GET['q'])) { echo $_GET['q']; } ?>" type="text" id="forumSearchInp" placeholder="search for...">
		<button class="w3-btn w3-large w3-white w3-hover-blue w3-mobile w3-border w3-quarter" id="forumSearchBtn"><i class="fa fa-search" aria-hidden="true"></i></button><br /><br />

		<table class="gr8-theme w3-table w3-card-2 w3-light-grey w3-text-black">
			<thead>
				<tr>
					<th>Post or Reply</th>
					<th>Date</th>
					<th>User</th>
				</tr>
			</thead>
			<tbody>
				<?php
					function truncateStr(string $mystr): string {
						$truncat = substr($mystr, 0, 30);
						if (strlen($mystr) >= 30) {
							$truncat .= '...';
						}
						return htmlspecialchars($truncat);
					}

					// Last refactor @4-11-25 9:10pm
					// Hopefully this doesn't need any more work
				
					// Update @10-11-25 4:24pm
					// What the fck is this sht
					// Refactor later please

					// Update @07-22-26 6:45pm
					// Okay yeah I'm refactoring
					
					//Honestly the fact it took me until November to *actually* do it is so fucking funny

					if (isset($_GET['q']) && $_GET['q']) {
						$dbu = DB_NAME;
						$dbf = DB_NAME3;
						$conn = Database::get($dbf);
						$conn2 = Database::get($dbu);

						$page = (!isset($_GET['page']) || (int)$_GET['page'] <= 0) ? 1 : (int)$_GET['page'];
						$query = $conn->real_escape_string($_GET['q']);

						$limit = 20;
						$offset = ($page - 1) * $limit;

						$count_result = $conn->query
						("SELECT COUNT(*) as post_count FROM messages
						WHERE (title LIKE '%$query%' OR content LIKE '%$query%')
						AND status != 'deleted'");

						$post_count = $count_result->fetch_assoc()['post_count'];
						$total_pages = ceil($post_count / $limit);
					?>

					<h4><?php echo $post_count ?> threads & replies, <?php echo $total_pages ?> pages, on page <?php echo $page ?></h4>
					<a class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo" href="?q=<?php echo $query ?>&page=<?php echo $page - 1 ?>">Back</a>
					&NonBreakingSpace;
					<a class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo" href="?q=<?php echo $query ?>&page=<?php echo $page + 1 ?>">Next</a>

					<br />Search results for <strong><em><?php echo htmlspecialchars($query) ?></em></strong><hr />

					<?php
						try {
							$result = $conn->query
							("SELECT t.id, u.username, t.content, t.timestamp, t.parent, t.last_page
							FROM {$dbf}.messages t
							LEFT JOIN {$dbu}.users u
							ON u.id = t.userid
							WHERE (t.title LIKE '%{$query}%' OR t.content LIKE '%{$query}%')
							AND t.status != 'deleted'
							AND t.deleted_at IS NULL
							AND u.deactive IS NULL
							ORDER BY t.id DESC
							LIMIT {$limit} OFFSET {$offset};");
						} catch (\Throwable $th) {
							throw $th;
						}

						while ($row = $result->fetch_assoc()) {
							(string)$username = $row['username'] ?? '[deleted]';

							if($row['parent'] === 0) {
								$display = truncateStr($row['content']);
								$link = "/topic/" . $row['id'] . "?p=" . $row['last_page'];
							} else {
								$display = truncateStr($row['content']);
								$link = "/topic/" . $row['parent'] . "?p=" . $row['last_page'];
							}

							echo "<tr><td><a href='" . $link . "'>" . $display . "</a></td>";
							echo "<td>" . time_ago($row['timestamp']) . "</td>";
							echo "<td><a href='/@" . urlencode($username) . "'>" . truncateStr($username) . "</a></td></tr>";

							unset($username, $display, $link);
						}
					}
				?>
			</tbody>
		</table>
	</div><br /><br />
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php';?>