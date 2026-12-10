<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/what_browser.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';

if(!loggedin()) {
    header('Location:login.php');
    exit;
}

$pageTitle = 'Sessions';
$pageDesc = 'Sessions';
$pageCanonical = APP_URL . '/acc/logins';
$pageScripts = ['/lib/account_sessions.js'];
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';

include('../navbar.php');
include('panel.php');
?>

    <?php
        $conn2 = Database::get(DB_NAME);

        $sessions = SessionManager::getSessions($conn2, $id);
        $sessionAmount = $sessions['count'];
        $current_browser = $sessions['browser'];
        $i = 0;
    ?>

    <h4><span id='session-amount'><?= $sessionAmount ?></span> active sessions. You are currently on <?= $current_browser ?>.</h4>

    <?php foreach ($sessions['sessions'] as $level => $row) : ?>
        <article id='sessionModal<?= $level ?>' class='gr8-theme w3-card-2 w3-light-grey w3-padding w3-margin-bottom w3-round w3-large'>
            <span>Last IP <?= $row['ip'] ?></span>
            <br />
            <span>On browser <?= $row['browser'] ?></span>
            <br />
            <span>Last active
                <time id='original' style='cursor: pointer;' datetime='<?= $row['time'] ?>'><?= $row['time_ago_formatted'] ?></time>
                <time id='complete' style='display: none; cursor: pointer;' datetime='<?= $row['time'] ?>'><?= $row['time_formatted'] ?></time>
            </span>
            <br />
            <?php if($row['can_revoke'] === true) : ?>
                <button data-id='<?= $row['id'] ?>' class='revoke-session w3-btn w3-red w3-hover-opacity w3-padding-small w3-round w3-border w3-border-pink'>
                    Revoke Session
                </button>
            <?php else : ?>
            <div class="w3-padding-small w3-round w3-amber w3-text-black">
                <span>This is your current session.</span>
                <br />
                <span>To logout on desktop, go to the sidebar, hover over your username or email and click "Logout".</span>
                <br />
                <span>To logout on mobile, the profile icon on the bottom menu, scroll all the way down to "Danger zone" and click "Logout". Then confirm.</span>
            </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <br />

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php' ?>