<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/account_settings.php';

if (isset($_GET['reactive']) && isset($_GET['token'])) {
    $sessionid_raw = $_GET['token'];
    $sessionid = hash('sha256', $sessionid_raw);
    $conn = Database::get(DB_NAME);

    if(isset($sessionid) && $sessionid) {
        $stmt = $conn->prepare("SELECT user FROM sessions WHERE id = ? LIMIT 1");
        $stmt->bind_param("s", $sessionid);
        $stmt->execute();

        $res = $stmt->get_result();
        $id = (int)$res->fetch_assoc()['user'];

        if(isset($id) && $id) {
            $stmt_select = $conn->prepare("SELECT id FROM users WHERE id = ? AND (deactive IS NOT NULL OR suspended != 0) LIMIT 1");
            $stmt_select->bind_param("i", $id);
            $stmt_select->execute();

            $res = $stmt_select->get_result();
            $id = (int)$res->fetch_assoc()['id'];

            if(isset($id) && $id) {
                $banned = User::isBannedByID($id);

                if(!$banned) {
                    $stmt_set = $conn->prepare("UPDATE users SET deactive = NULL, suspended = 0 WHERE id = ? LIMIT 1");
                    $stmt_set->bind_param("i", $id);

                    if ($stmt_set->execute()) {
                        session_regenerate_id(true);
                        $_SESSION['userid'] = $id;
                        $_SESSION['tokenid'] = $sessionid_raw;

                        echo json_encode(['success' => true]);
                        header('Location:login.php');
                        exit;
                    }
                }
            }
        }
    }

    echo json_encode(['success' => false, 'error' => 'Couldn\'t restore your account. Please try again later.']);
    exit;
}

if (!loggedin()) {
    exit;
}

if (!isset($_GET['user']) || $_GET['user'] !== md5($current_user->admin)) {
    http_response_code(404);
    exit;
}
?>

<?php
    $pageTitle = "Delete Account";
    $pageCanonical = APP_URL . '/acc/delete/' . md5($current_user->admin);
    $pageScripts = ['/lib/account_deactive.js'];
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';

    include '../navbar.php';
?>

    <div id="ajax-error" class="error w3-red w3-padding w3-margin-bottom w3-round w3-border w3-border-pink"></div>

    <h2>Delete Account</h2>
    <p>This will delete or anonymize all information accociated with <b>@<?= htmlentities($current_user->username) ?></b>.</p>
    <p>You can restore your account up until 14 days after you start the process. After those 14 days, all of your account data will be anonymized or deleted.</p>

    <form id="deactiveform" class="w3-container" method='post' action='/ajax/account_settings.php'>
        <p><a href="forgot_pwd">Forgot password?</a></p>
        <p><input class="login-input w3-input w3-border w3-mobile" type="password" name="password" size="50px" placeholder="Password" required /></p>
        <input type="hidden" value="true" name="deactive_account" />

        <input type="submit" value="Delete Account" class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo" id="deactivebtn" name="deactive_account" />
        <a href="/acc/" class="w3-btn w3-white w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-grey" id="cancelbtn" name="cancelbtn">Cancel</a>
    </form>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php'; ?>