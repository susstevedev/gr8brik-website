<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/numbers.php';

$conn = Database::get(DB_NAME);
$conn2 = Database::get(DB_NAME2);

if (isset($_GET['feature_v3'])) {
    $dbc = DB_NAME2;
    $dbu = DB_NAME;

    $limit = isset($_GET['max']) ? $_GET['max'] : 8;
    $limit = filter_var($limit, FILTER_VALIDATE_INT);

    $sql = "SELECT m.*, u.username, p.picture_small, p.picture
    FROM {$dbc}.model m
    LEFT JOIN {$dbu}.users u
    ON u.id = m.user
    LEFT JOIN {$dbu}.user_profiles p
    ON p.userid = m.user
    WHERE m.feature = 1
    AND u.deactive IS NULL
    ORDER BY date DESC
    LIMIT {$limit}";

    $stmt = $conn2->prepare($sql);
    $stmt->execute();
    $result2 = $stmt->get_result();
    $creation_count = 0;
    $creations = [];

    while ($row2 = $result2->fetch_assoc()) {
        $truncated_name = substr($row2['name'], 0, 30);
        if (strlen($row2['name']) >= 30) {
            $truncated_name .= "...";
        }

        $username = $row2['username'] ?? 'User';
        $truncated_username = substr($username, 0, 15);
        if (strlen($username) >= 15) {
            $truncated_username .= "...";
        }

        $thumb = APP_URL . '/img/cre/' . $row2['id'] . strstr($row2['screenshot'], '.');

        $creation_count++;
        $creations[] = [
            'creId' => $row2['id'],
            'user' => [
                'id' => $row2['user'],
                'name' => $truncated_username,
                'pfp_mini' => $row2['picture_small'],
                'pfp_max' => $row2['picture'],
            ],
            'urls' => [
                'creation' => APP_URL . '/creations/' . $row2['id'],
                'user' => APP_URL . '/@' . urlencode($row2['username'] ?? ''),
                'user_ajax' => APP_URL . '/ajax/profile?profile=true&actorId=' . $row2['user'],
                'creation_ajax' => APP_URL . '/ajax/v2/creations?getCreation=true&id=' . $row2['id'],
                'comments_ajax' => APP_URL . '/ajax/v2/creations?comments=true&id=' . $row2['id'],
            ],
            'stats' => [
                'views' => $row2['views'],
                'likes' => $row2['likes'],
                'comments' => $row2['replies'],
                'filesize' => $row2['size'],
            ],
            'title' => $truncated_name,
            'thumb' => $thumb,
            'thumb_raw' => $row2['screenshot'],
            'date' => time_ago($row2['date']),
            'date_raw' => $row2['date'],
        ];
    }

    header('Content-type: application/json');
    echo json_encode([
        'count' => $creation_count,
        'creations' => $creations
    ]);
    exit;
}
?>
<?php
        $pageTitle = 'Creations';
        $pageDesc = 'Creations Page';
        require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';
        include 'navbar.php';
    ?>

    <div class="w3-container">
        <span class="w3-left">
            <h2>Creations</h2>
        </span>
        <span class="w3-right">
            <a href="/modeler" class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo">
                <i class="fa fa-cubes" aria-hidden="true"></i>
                <span>Start Building</span>
            </a>
        </span>
    </div>

    <?php
        $page = isset($_GET['p']) ? (int)$_GET['p'] : 1;
        $offset = ($page - 1) * 12;
        $sorting = isset($_GET['sort']) ? $_GET['sort'] : "following";
        $searching = isset($_GET['q']) ? $_GET['q'] : "";

        $dbu = DB_NAME;
        $dbc = DB_NAME2;

        $sort_options = [
            'follow' => ['sql' => null, 'label' => 'Following'],
            'feature' => ['sql' => 'AND feature = 1 ORDER BY date DESC', 'label' => 'Featured'],
            'all' => ['sql' => 'ORDER BY id DESC', 'label' => 'All'],
            'views' => ['sql' => 'ORDER BY views DESC', 'label' => 'Most viewed'],
            'size' => ['sql' => 'ORDER BY size DESC', 'label' => 'Biggest in filesize'],
            'likes' => ['sql' => 'ORDER BY likes DESC', 'label' => 'Most favorited'],
            'az' => ['sql' => 'ORDER BY name ASC', 'label' => 'Alphabetical A-Z'],
            'za' => ['sql' => 'ORDER BY name DESC', 'label' => 'Alphabetical Z-A'],
            'oldest' => ['sql' => 'ORDER BY date ASC', 'label' => 'Oldest'],
            'newest' => ['sql' => 'ORDER BY date DESC', 'label' => 'Newest'],
        ];

        $query_back = ["p" => $page - 1];
        $query_forward = ["p" => $page + 1];

        if(isset($_GET['q'])) {
            $query_back['q'] = $_GET['q'];
            $query_forward['q'] = $_GET['q'];
        }

        if(isset($_GET['sort'])) {
            $query_back['sort'] = $_GET['sort'];
            $query_forward['sort'] = $_GET['sort'];
        }

        if(isset($_GET['t'])) {
            $query_back['t'] = $_GET['t'];
            $query_forward['t'] = $_GET['t'];
        }

        if(isset($_GET['tid'])) {
            $query_back['tid'] = $_GET['tid'];
            $query_forward['tid'] = $_GET['tid'];
        }
    ?>

    <a href="?<?= http_build_query($query_back) ?>"><button class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo">Back</button></a>&nbsp;
    <a href="?<?= http_build_query($query_forward) ?>"><button class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo">Forward</button></a>

    <div class="w3-container w3-margin-top w3-right w3-mobile" id="sorting-options">
        <form id="list-search-cre" name="list-search-cre" class="w3-mobile w3-white w3-border w3-border-grey" method="get" action="">
            <button form="list-search-cre" class="w3-btn w3-hover-none" id="search-button-2">
                <i class="fa fa-search" aria-hidden="true"></i>
            </button>
            <input name="q" class="w3-padding" type="text" value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : null ?>" id="search-input-2" placeholder="Search for..." style="border:none; outline:none;">
        </form>

        <form id="list-tags-cre" name="list-tags-cre" class="w3-mobile w3-white w3-border w3-border-grey" method="get" action="">
            <button form="list-tags-cre" class="w3-btn w3-hover-none">
                <i class="fa fa-search" aria-hidden="true"></i>
            </button>
            <input name="t" class="w3-padding" type="text" value="<?php echo isset($_GET['t']) ? htmlspecialchars($_GET['t']) : null ?>" placeholder="Tags (seperated by comma)" style="border:none; outline:none;">
        </form>

        <form id="sorting" name="sorting" method="get">
            <label for="sort"><span>Sort by&nbsp;</span></label>

            <select class="w3-select w3-light-grey w3-border w3-border-grey" name="sort" id="sort">
                <option disabled>Select...</option>

                <?php
                $selected_sort = isset($_GET['sort']) ? $_GET['sort'] : 'follow';

                foreach ($sort_options as $k => $v) {
                    $selected = ($selected_sort === $k) ? 'selected' : null;
                    echo "<option value='{$k}' {$selected}>{$v['label']}</option>";
                }
                ?>
            </select>

            <button class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo" type="submit">
                <i class="fa fa-filter" aria-hidden="true"></i>
                <span>Apply</span>
            </button>
        </form>
    </div>

    <div class="w3-row-padding" id="main-creations-grid">
        <?php
        $is_search = false;
        $sql_begin = "SELECT
                    m.id, m.name, m.screenshot, m.date, m.views, m.replies, m.likes, m.size, u.username, u.email, u.id AS userid, u.admin AS useradmin, p.picture_small AS profile_picture
                    FROM {$dbc}.model m
                    LEFT JOIN {$dbu}.users u
                    ON u.id = m.user
                    LEFT JOIN {$dbu}.user_profiles p
                    ON p.userid = m.user
                    WHERE m.visibility = 'public'
                    AND u.deactive IS NULL";

        $sql = "{$sql_begin} {$sort_options['all']['sql']} LIMIT 12 OFFSET {$offset}";

        if (loggedin() && isset($current_user)) {
            $id = $current_user->id ?? 0;

            $stmt = $conn->prepare('SELECT 1 FROM follow WHERE userid = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $has_follows = $stmt->get_result()->fetch_assoc();

            if ($has_follows) {
                $sql = "{$sql_begin} AND m.user IN (SELECT profileid FROM follow WHERE userid = {$id}) ORDER BY m.date DESC LIMIT 12 OFFSET {$offset}";

                if ((isset($_GET['sort']) && $_GET['sort'] === "follow") || (empty($_GET['sort']) && empty($_GET['q']) && empty($_GET['t']) && empty($_GET['tid']))) {
                    echo '<div class="w3-col s12 w3-margin-bottom w3-panel w3-light-grey w3-round">';
                    echo '<p>You can get a better feed by following more people. <a href="/users">Find people to follow</a>.</p>';
                    echo '</div>';
                }
            } else {
                echo '<div class="w3-col s12 w3-margin-bottom w3-panel w3-light-grey w3-round">';
                echo '<h4>You\'re not following anyone</h4>';
                echo '<p>Start following people to engage with more people and get a custom feed. <a href="/users">Find people to follow</a>.</p>';
                echo '<a href="/rules">Rules</a> • <a href="/terms">Terms and Conditions</a> • <a href="/privacy">Privacy Policy</a>';
                echo '</div>';
            }
        } else if ((isset($_GET['sort']) && $_GET['sort'] === "follow") || (empty($_GET['sort']) && empty($_GET['q']) && empty($_GET['t']) && empty($_GET['tid']))) {
            echo '<div class="w3-col s12 w3-margin-bottom w3-panel w3-light-grey w3-round">';
            echo '<h4>You\'re not logged in</h4>';
            echo '<p><a href="/acc/login.php">Login</a> or <a href="/acc/register.php">register</a> to follow and engage with people.</p>';
            echo '<a href="/rules">Rules</a> • <a href="/terms">Terms and Conditions</a> • <a href="/privacy">Privacy Policy</a>';
            echo '</div>';
        }

        if (isset($_GET['q']) && $_GET['q']) {
            $is_search = true;
            $query = trim($_GET['q']);
            $search = "%" . $conn2->real_escape_string(htmlspecialchars($query)) . "%";

            $stmt = $conn2->prepare("{$sql_begin} AND (name LIKE ? OR description LIKE ?) LIMIT 12 OFFSET {$offset}");
            $stmt->bind_param('ss', $search, $search);
            $stmt->execute();
            $result2 = $stmt->get_result();

            echo '<div class="w3-col s12"><p>Search results for <b>' . htmlspecialchars($query) . '</b></p></div>';
        }

        if ((isset($_GET['t']) && $_GET['t']) || (isset($_GET['tid']) && $_GET['tid'])) {
            $is_search = true;
            $is_names = isset($_GET['t']) ? true : (isset($_GET['tid']) ? false : null);
            $query = trim($is_names ? $_GET['t'] : $_GET['tid']);
            $tags = array_filter(array_map('trim', explode(',', $query)));

            /*$tags_sql_begin = "SELECT
                m.id, m.name, m.screenshot, m.date, m.views, m.replies, m.likes, m.size,
                u.username, u.email, u.id AS userid, u.admin AS useradmin, p.picture_small AS profile_picture
                FROM {$dbc}.model m
                LEFT JOIN {$dbu}.users u
                ON u.id = m.user
                LEFT JOIN {$dbu}.user_profiles p
                ON p.userid = m.user
                JOIN {$dbc}.model_tags mt ON m.id = mt.model_id
                JOIN {$dbc}.tags t ON t.id = mt.tag_id
                WHERE t.%s IN (%s)
                AND m.visibility = 'public'
                AND u.deactive IS NULL
                LIMIT 12 OFFSET {$offset}";*/

            if (!empty($tags)) {
                $placeholders = implode(', ', array_fill(0, count($tags), '?'));

                $tags_sql_begin =
                "SELECT DISTINCT
                    m.id, m.name, m.screenshot, m.date, m.views, m.replies, m.likes, m.size,
                    u.username, u.email, u.id AS userid, u.admin AS useradmin,
                    p.picture_small AS profile_picture,
                    (SELECT GROUP_CONCAT(DISTINCT tag_name ORDER BY tag_name ASC SEPARATOR ', ')
                    FROM {$dbc}.tags
                    WHERE %s IN ($placeholders)) AS tag_names
                FROM {$dbc}.model m
                LEFT JOIN {$dbu}.users u ON u.id = m.user
                LEFT JOIN {$dbu}.user_profiles p ON p.userid = m.user
                WHERE m.visibility = 'public'
                AND u.deactive IS NULL
                AND EXISTS (
                    SELECT 1
                    FROM {$dbc}.model_tags mt
                    INNER JOIN {$dbc}.tags t ON t.id = mt.tag_id
                    WHERE mt.model_id = m.id
                    AND t.%s IN ($placeholders)
                )
                ORDER BY m.date DESC
                LIMIT 12 OFFSET {$offset}";

                $sql = $is_names ? vsprintf($tags_sql_begin, ['tag_name', 'tag_name']) : vsprintf($tags_sql_begin, ['id', 'id']);
                $stmt = $conn2->prepare($sql);
                $types = str_repeat('ss', count($tags));
                $stmt->bind_param($types, ...$tags, ...$tags);
                $stmt->execute();
                $result2 = $stmt->get_result();
                $rows = $result2->fetch_all(MYSQLI_ASSOC);

                if(isset($rows[0])) {
                    echo '<div class="w3-col s12"><p>Creations tagged <b>' . $rows[0]['tag_names'] . '</b></p></div>';
                }
            }
        }

        if (isset($_GET['sort'])) {
            if (array_key_exists($_GET['sort'], $sort_options)) {
                if(isset($sort_options[$_GET['sort']]['sql'])) {
                    $sort = $sort_options[$_GET['sort']]['label'];
                    $sort_sql = $sort_options[$_GET['sort']]['sql'];

                    $sql = "{$sql_begin} AND m.removed = 0 {$sort_sql} LIMIT 12 OFFSET {$offset}";

                    echo '<div class="w3-col s12"><p>Sorting by <b>' . $sort . '</b></p></div>';
                }
            }
        }

        if (!$is_search && $page > 0) {
            $stmt = $conn2->prepare($sql);
            $stmt->execute();
            $result2 = $stmt->get_result();
        }
        ?>

        <?php if (isset($result2) && $result2 !== null && $result2->num_rows > 0): ?>
            <?php if($is_search): ?>
                <div class="w3-col s12">
                    <h4><i class="fa fa-info-circle w3-padding-small" aria-hidden="true"></i><?= $result2->num_rows; ?> creations found</h4>
                </div>
            <?php endif; ?><br />

            <?php
                $rows = isset($rows) ? $rows : $result2->fetch_all(MYSQLI_ASSOC); //hack for tags

                foreach($rows as $row):
                    if (empty($row['name'])) {
                        $row['name'] = ($row['username'] ?? 'User') . "'s creation";
                    }

                    $truncatedName = (mb_strlen($row['name']) > 30) ? mb_substr($row['name'], 0, 30) . '...' : $row['name'];
                    $thumb = APP_URL . '/img/cre/' . $row['id'] . strstr($row['screenshot'], '.');
            ?>

                <!-- new ui because old one got boring -->
                <div class="w3-col l3 m6 s12 w3-margin-bottom">
                    <div class="gr8-theme w3-card-2 w3-light-grey w3-padding creation-card w3-padding w3-round">
                        <a href="/creations/<?= $row['id']; ?>" class="creation-link">
                            <img src="<?= !empty($thumb) ? $thumb : '/img/no_image.png'; ?>" loading="lazy" class="cre-image w3-hover-opacity w3-card-2 w3-grey w3-round w3-border w3-border-light-grey creation-thumbnail" alt="<?= htmlspecialchars($truncatedName); ?>">
                            <h4 class="creation-title"><?= htmlspecialchars($truncatedName); ?></h4>
                        </a>
                        <div class="creation-meta">
                            <span class="meta-author" data-userid="<?= $row['userid'] ?>">
                                <?php if (!$row['userid']) { ?>
                                    By <i>Deleted User</i>
                                <?php } else { ?>
                                    By <a class="<?= $row['useradmin'] ? 'w3-text-red' : null ?>" href="<?= !empty($row['username']) ? '/@' . rawurlencode($row['username']) : '/users/' . $row['userid'] ?>"><img src="<?= $row['profile_picture'] ?? User::gravatar($row['email'], 25) ?>" class="w3-circle" width="20px" height="20px" alt="Profile Picture" loading="lazy" /><i class="fa fa-at" aria-hidden="true"></i><?= $row['username'] ?></a>
                                <?php } ?>
                                on <?= date("d M Y", strtotime($row['date'])) ?>
                            </span>

                            <div class="meta-stats">
                                <span class="views"><i class="fa fa-eye"></i> <?= Numbers::format($row['views'] ?? 0) ?> views</span> •
                                <span class="favs"><i class="fa fa-star"></i> <?= Numbers::format($row['likes'] ?? 0) ?> favorites</span> •
                                <span class="comments"><i class="fa fa-comments"></i> <?= Numbers::format($row['replies'] ?? 0) ?> comments</span>
                                <span class="w3-right"><?= Numbers::filesize($row['size'] ?? 0) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

            <?php
                endforeach;
            else :
                echo '<div class="w3-col s12 w3-center w3-padding-large"><b>¯\_(ツ)_/¯ No creations found. Sorry!</b></div>';
            endif;
        ?>

    </div>
<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php'; ?>