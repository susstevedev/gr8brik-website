<?php
	require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/mysql.php';
	require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/forum.php';

    $conn = Database::get(DB_NAME3);
    $forumo = new AnotherForumRefactor($conn, Database::get(DB_NAME));

    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $category_slug = isset($_GET['cat']) ? $_GET['cat'] : null;
    $limit = 8;
    $offset = ($page - 1) * $limit;

    if($page - 1 < 1) { 
        $pDown = 1;
    } else {
        $pDown = $page - 1; 
    }
    $pUp = $page + 1;

    $count_result = $conn->query("SELECT COUNT(*) as post_count FROM forum_threads");
    $post_count = $count_result->fetch_assoc()['post_count'];
    $reply_count_result = $conn->query("SELECT COUNT(*) as post_count FROM forum_posts");

    $stats = [
        'post_count' => $post_count,
        'reply_count' => $reply_count_result->fetch_assoc()['post_count'],
        'total_pages' => ceil($post_count / $limit)
    ];

    if($category_slug) {
        $stmt = $conn->prepare("SELECT id, name, description FROM forum_categories WHERE slug = ?");
        $stmt->execute([$category_slug]);
        $result = $stmt->get_result();
        $category_row = $result->fetch_assoc();
    }

    $pageTitle = $category_row['name'] ?? "Community forums";
	$pageDesc = $category_row['description'] ?? "Talk on the Gr8Brik community forums";
	$pageCanonical = isset($category_row) ? APP_URL . '/com/' . $category_slug : APP_URL . '/com/';
	$pageScripts = ['/lib/forum.js'];

	require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';
	include '../navbar.php';
?>

    <div class="w3-center">
		<a href="post">
			<button class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo">Create a Topic</button>
		</a><br /><br />

		<input value="<?php if (isset($_GET['q'])) { echo $_GET['q']; } ?>" type="text" id="forumSearchInp" class="w3-padding w3-border w3-border-grey" placeholder="search for...">
		<button id="forumSearchBtn" class="w3-btn w3-blue w3-hover-opacity w3-padding-small w3-round-small w3-border w3-border-indigo"><i class="fa fa-search" aria-hidden="true"></i></button>

        <?php if($category_slug && $category_row) : ?>
            <ul>
                <li><?= $stats['post_count'] ?> threads, <?= $stats['reply_count'] ?> replies</li>
                <li>Page <?= $page ?> / <?= $stats['total_pages'] ?></li>
            </ul>

            <a href="?page=<?= $pDown ?>"><button class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo">Back</button></a>
            <a href="?page=<?= $pUp ?>"><button class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo">Foward</button></a>

            <br /><div id="arrownavbarthingy" class="w3-margin-top"><a href="/com/">Community Forums</a> > <b><?= $category_row['name'] ?></b></div>
            <hr />

            <table class="gr8-theme w3-table w3-card-2 w3-light-grey" style="color:black;">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Date</th>
                        <th>User name</th>
                        <th>Last post by</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                    $dbu = DB_NAME;
                    $dbf = DB_NAME3;
                    $conn = Database::get($dbf);

                    $stmt = $conn->prepare("SELECT t.id, u.username, ulp.username AS posted_by, t.title, t.created, t.last_active, t.page, t.is_pinned
                            FROM {$dbf}.forum_threads t
                            INNER JOIN {$dbf}.forum_categories c
                            ON c.slug = ? AND t.category = c.id
                            LEFT JOIN {$dbu}.users u
                            ON u.id = t.userid AND u.deactive IS NULL AND u.suspended = 0
                            LEFT JOIN {$dbu}.users ulp
                            ON t.posted_by IS NOT NULL AND ulp.id = t.posted_by AND ulp.deactive IS NULL AND ulp.suspended = 0
                            ORDER BY t.is_pinned DESC, t.created DESC
                            LIMIT $limit OFFSET $offset;");
                    $stmt->execute([$category_slug]);
                    $result = $stmt->get_result();

                    while ($row = $result->fetch_assoc()) {
                        $username = $row['username'] ?? '';

                        if($row['page'] <= 0) {
                            $row['page'] = 1;
                        }

                        if(!$row['is_pinned']) {
                            $icon = "<i class='fa fa-users w3-padding-small w3-text-grey' aria-hidden='true' title='General Post'></i>";
                        } else {
                            $icon = "<i class='fa fa-map-pin w3-padding-small w3-text-grey' aria-hidden='true' title='Pinned Post'></i>";
                        }

                        $shortTitle = substr($row['title'], 0, 25);
                        if (strlen($row['title']) > 25) {
                            $shortTitle .= "...";
                        }

                        if(empty($shortTitle)) {
                            $shortTitle = 'Untitled';
                        }

                        echo "<tr><td><a href='/com/" . urlencode($category_slug) . '/' . $row['id'] . "/" . $row['page'] . "'>" . $icon . htmlspecialchars($shortTitle) . "</a></td>";
                        echo "<td><i class='fa fa-calendar-o w3-padding-small w3-text-grey' aria-hidden='true'></i>" . $row['created'] . "</td>";
                        echo "<td><a href='/@" . urlencode($username) . "'><i class='fa fa-at w3-padding-small w3-text-grey' aria-hidden='true'></i>" . $username . "</a></td>";
                        echo "<td><a href='/@" . urlencode($row['posted_by'] ?? $username) . "'><i class='fa fa-at w3-padding-small w3-text-grey' aria-hidden='true'></i>" . $row['posted_by'] ?? $username . "</a></td></tr>";
                        $username = null;
                        $shortTitle = null;
                    }

                    if(APP_CONFIG['APP_FEATURES']['BLOG_ENABLE']) {
                        $conn = Database::get(DB_NAME4);
                        $sql = "SELECT id, user, title, post, date FROM posts ORDER BY date DESC LIMIT $limit OFFSET $offset";
                        $stmt = $conn->prepare($sql);
                        $stmt->execute();
                        $result = $stmt->get_result();

                        while ($row = $result->fetch_assoc()) {
                            $user_row = User::getUser($row['user']);
                            $username = $user_row->username ?? null;

                            $shortTitle = substr($row['title'], 0, 25);
                            if (strlen($row['title']) > 25) {
                                $shortTitle .= "...";
                            }

                            if(empty($shortTitle)) {
                                $shortTitle = 'Untitled';
                            }

                            $date = date("Y-m-d H:i:s", $row['date']);

                            echo "<tr><td><a href='http://blog.gr8brik.rf.gd/t/" . $row['id'] . "' target='_blank'><i class='fa fa-pencil-square w3-padding-small w3-text-grey' aria-hidden='true' title='Blog Post'></i>" . htmlspecialchars($shortTitle) . "</a></td>";
                            echo "<td><i class='fa fa-calendar-o w3-padding-small w3-text-grey' aria-hidden='true'></i>" . $date . "</td>";
                            echo "<td><i class='fa fa-at w3-padding-small w3-text-grey' aria-hidden='true'></i>" . $username . "</td>";
                            echo "<td><i class='fa fa-at w3-padding-small w3-text-grey' aria-hidden='true'></i>" . $username . "</td></tr>";
                            $username = null;
                        }
                    }
                ?>
            </tbody></table><br />
    <?php else : ?>
        <br /><div id="arrownavbarthingy" class="w3-margin-top"><b>Community Forums</b></div>
        <hr /><table class="gr8-theme w3-table w3-card-2 w3-light-grey" style="color:black;">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($forumo->getAllCategories() as $id => $row) { ?>
                    <tr>
                        <td><a href='<?= urlencode($row['slug']) ?>'><h4><?= htmlspecialchars($row['name']) ?></h4></a></td>
                        <td><i class='fa fa-calendar-o w3-padding-small w3-text-grey' aria-hidden='true'></i><?= htmlspecialchars($row['description']) ?></td>
                    </tr>
            <?php } ?>
        </tbody></table><br />
    <?php endif; ?>
        <br /><br />
    </div>
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php';?>