<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';

if(!loggedin()) {
    header('Location:login.php');
}
?>

<?php
    $pageTitle = 'Social';
    $pageDesc = 'View who you follow and who follows you';
    $pageCanonical = APP_URL . '/acc/following/';
    $pageScripts = ['/lib/account_following.js'];

    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';
 
    include '../navbar.php';
    include 'panel.php';
?>

    <div class="message w3-padding-small w3-round-small w3-card-2 w3-yellow w3-text-black">
        <p>Some accounts may not appear here.</p>
    </div><br />

    <div class="w3-bar">
        <div data-testid="followingtab" class='w3-bar-item w3-bottombar' style="width: 25%; text-align: center;" onclick="updateTab('followingtab')">Following</div>
        <div data-testid="followerstab" class='w3-bar-item w3-bottombar' style="width: 25%; text-align: center;" onclick="updateTab('followerstab')">Followers</div>
        <div data-testid="blockedtab" class='w3-bar-item w3-bottombar' style="width: 25%; text-align: center;" onclick="updateTab('blockedtab')">Blocking</div>
        <div data-testid="blockertab" class='w3-bar-item w3-bottombar' style="width: 25%; text-align: center;" onclick="updateTab('blockertab')">Blockers</div>
    </div>

    <?php
        $conn2 = Database::get(DB_NAME);
        $following_rows = [];
        $followers_rows = [];
        $blocker_rows = [];
        $blocking_rows = [];
        $id = $current_user->id ?? 0;

        $stmt_following = $conn2->prepare("SELECT DISTINCT u.* FROM follow f JOIN users u ON f.profileid = u.id WHERE f.userid = ? AND u.deactive IS NULL ORDER BY f.id DESC");
        $stmt_following->execute([$id]);
        $result = $stmt_following->get_result();

        while ($row = $result->fetch_assoc()) {
            $following_rows[] = $row;
        }
        $stmt_following->close();

        $stmt_followers = $conn2->prepare("SELECT DISTINCT u.* FROM follow f JOIN users u ON f.userid = u.id WHERE f.profileid = ? AND u.deactive IS NULL ORDER BY f.id DESC");
        $stmt_followers->execute([$id]);
        $result = $stmt_followers->get_result();

        while ($row = $result->fetch_assoc()) {
            $followers_rows[] = $row;
        }
        $stmt_followers->close();

        $stmt_blocked = $conn2->prepare("SELECT DISTINCT u.* FROM user_blocks b JOIN users u ON b.profileid = u.id WHERE b.userid = ? AND u.deactive IS NULL ORDER BY b.id DESC");
        $stmt_blocked->bind_param("i", $id);
        $stmt_blocked->execute();
        $result = $stmt_blocked->get_result();

        while ($row = $result->fetch_assoc()) {
            $blocking_rows[] = $row;
        }
        $stmt_blocked->close();

        $stmt_blockers = $conn2->prepare("SELECT DISTINCT u.* FROM user_blocks b JOIN users u ON b.userid = u.id WHERE b.profileid = ? AND u.deactive IS NULL ORDER BY b.id DESC");
        $stmt_blockers->bind_param("i", $id);
        $stmt_blockers->execute();
        $result = $stmt_blockers->get_result();

        while ($row = $result->fetch_assoc()) {
            $blocker_rows[] = $row;
        }
        $stmt_blockers->close();
	?>

    <div id='followingtab' class='tab w3-row-padding w3-animate-opacity w3-hide'>
        <h4>Who you follow</h4>
        <?php foreach ($following_rows as $row) : ?>
            <?php
                $profileid = (int)$row['id'];

                $clean_username = htmlspecialchars($row['username'] ?? '', ENT_QUOTES, 'UTF-8');
                $clean_description = htmlspecialchars($row['description'] ?? '', ENT_QUOTES, 'UTF-8');
                $clean_age = time_ago($row['age']);
                $url_username = strtolower(urlencode($row['username'] ?? ''));
            ?>

            <article class="w3-col w3-section w3-padding w3-card-2 w3-light-grey w3-round w3-border w3-border-grey w3-row" xclass='gr8-theme w3-card-2 w3-light-grey w3-padding w3-margin-bottom w3-large'>
                <a href='/@<?= $url_username ?>'><h4><i class="fa fa-at" aria-hidden="true"></i><?= $clean_username ?></h4></a>

                <?php !empty($clean_description) ? "<p>{$clean_description}</p>" : ''; ?>
                <p>Registered <?= $clean_age ?></p>

                <form id='unfollow-<?= $profileid ?>' method='post' action='/users/<?= $profileid ?>'></form>
                <input form='unfollow-<?= $profileid ?>' type='submit' value='Unfollow' name='unfollow' class='w3-btn w3-red w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-pink'>
            </article>
        <?php endforeach; ?>
    </div>

    <div id='followerstab' class='tab w3-row-padding w3-animate-opacity w3-hide'>
        <h4>Who follows you</h4>
        <?php foreach ($followers_rows as $row) : ?>
            <?php
                $profileid = (int)$row['id'];

                $clean_username = htmlspecialchars($row['username'] ?? '', ENT_QUOTES, 'UTF-8');
                $clean_description = htmlspecialchars($row['description'] ?? '', ENT_QUOTES, 'UTF-8');
                $clean_age = time_ago($row['age']);
                $url_username = strtolower(urlencode($row['username'] ?? ''));
            ?>

            <article class="w3-col w3-section w3-padding w3-card-2 w3-light-grey w3-round w3-border w3-border-grey w3-row" xclass='gr8-theme w3-card-2 w3-light-grey w3-padding w3-margin-bottom w3-large'>
                <a href='/@<?= $url_username ?>'><h4><i class="fa fa-at" aria-hidden="true"></i><?= $clean_username ?></h4></a>

                <?php !empty($clean_description) ? "<p>{$clean_description}</p>" : ''; ?>
                <p>Registered <?= $clean_age ?></p>
            </article>
        <?php endforeach; ?>
    </div>

    <div id='blockedtab' class='tab w3-row-padding w3-animate-opacity w3-hide'>
        <h4>Who you blocked</h4>
        <?php foreach ($blocking_rows as $row) : ?>
            <?php
                $profileid = (int)$row['id'];

                $clean_username = htmlspecialchars($row['username'] ?? '', ENT_QUOTES, 'UTF-8');
                $clean_description = htmlspecialchars($row['description'] ?? '', ENT_QUOTES, 'UTF-8');
                $clean_age = time_ago($row['age']);
                $url_username = strtolower(urlencode($row['username'] ?? ''));
            ?>

            <article class="w3-col w3-section w3-padding w3-card-2 w3-light-grey w3-round w3-border w3-border-grey w3-row" xclass='gr8-theme w3-card-2 w3-light-grey w3-padding w3-margin-bottom w3-large'>
                <a href='/@<?= $url_username ?>'><h4><i class="fa fa-at" aria-hidden="true"></i><?= $clean_username ?></h4></a>

                <?php !empty($clean_description) ? "<p>{$clean_description}</p>" : ''; ?>
                <p>Registered <?= $clean_age ?></p>

                <form id='unblock-<?= $profileid ?>' method='post' action='/users/<?= $profileid ?>'></form>
                <input form='unblock-<?= $profileid ?>' type='submit' value='Unblock' name='unblock' class='w3-btn w3-red w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-pink'>
            </article>
        <?php endforeach; ?>
    </div>

    <div id='blockertab' class='tab w3-row-padding w3-animate-opacity w3-hide'>
        <h4>Who blocks you</h4>
        <?php foreach ($blocker_rows as $row) : ?>
            <?php
                $profileid = (int)$row['id'];

                $clean_username = htmlspecialchars($row['username'] ?? '', ENT_QUOTES, 'UTF-8');
                $clean_description = htmlspecialchars($row['description'] ?? '', ENT_QUOTES, 'UTF-8');
                $clean_age = time_ago($row['age']);
                $url_username = strtolower(urlencode($row['username'] ?? ''));
            ?>

            <article class="w3-col w3-section w3-padding w3-card-2 w3-light-grey w3-round w3-border w3-border-grey w3-row" xclass='gr8-theme w3-card-2 w3-light-grey w3-padding w3-margin-bottom w3-large'>
                <a href='/@<?= $url_username ?>'><h4><i class="fa fa-at" aria-hidden="true"></i><?= $clean_username ?></h4></a>

                <?php !empty($clean_description) ? "<p>{$clean_description}</p>" : ''; ?>
                <p>Registered <?= $clean_age ?></p>
            </article>
        <?php endforeach; ?>
    </div>

    <?php include '../linkbar.php' ?>
</body>
</html>