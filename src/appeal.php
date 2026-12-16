<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';

//rahhh fixing the old page that no one uses because it was an sql vulnerability rahh
if (isset($_POST['new_appeal'])) {
    $conn = Database::get(DB_NAME);

    $appeal_text = isset($_POST['appealbox']) ? $_POST['appealbox'] : null;
    $email = isset($_POST['email']) ? $_POST['email'] : null;

    if(empty($appeal_text)) {
        exit(json_encode(['success' => false, 'message' => 'Appeal text is empty']));
    }

    if(empty($email)) {
        exit(json_encode(['success' => false, 'message' => 'Please provide the email of your account']));
    }

    $end_date = time() + 604800;

    $u_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $u_stmt->bind_param("s", $email);
    $u_stmt->execute();
    $result = $u_stmt->get_result();
    $uid = $result->fetch_assoc()['id'] ?? null;
    $u_stmt->close();

    if(!isset($uid) || $uid === null) {
        exit(json_encode(['success' => false, 'message' => 'An account with this email address doesn\'t exist']));
    }

    $stmt_sus = $conn->prepare("SELECT 1 FROM user_bans WHERE userid = ? AND (expires IS NULL OR expires >= CURRENT_TIMESTAMP()) AND revoked IS NULL LIMIT 1");
    $stmt_sus->bind_param("i", $uid);
    $stmt_sus->execute();
    $res_sus = $stmt_sus->get_result();

    if($res_sus->num_rows === 0) {
        exit(json_encode(['success' => false, 'message' => 'User account is not suspended']));
    }

    $a_stmt = $conn->prepare("INSERT INTO appeals (user, reason, end_date) VALUES (?, ?, ?)");
    $a_stmt->bind_param("iss", $uid, $appeal_text, $end_date);

    if ($a_stmt->execute()) {
        $a_stmt->close();

        exit(json_encode(['success' => true, 'header' => 'Success!', 'message' => 'Your ban appeal has been submitted.']));
    } else {
        exit(json_encode(['success' => false, 'message' => 'Failed to submit appeal.']));
    }
}

$pageTitle = "Appeal a suspension";
$pageCanonical = APP_URL . '/appeal';
$pageScripts = ['/lib/admin.js'];
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';

include 'navbar.php';
?>

<div class="w3-container w3-center">
    <div id="pageOne" class="w3-row-padding">
        <h2 class="header">Appeal</h2>
        <p class="text">This page is for appealing an account suspension. We usually recommend emailing <?php echo DB_MAIL ?> instead because this page doesn't really get updated that often.</p>

        <form id="appealUser" method="post" action="">
            <input type="hidden" value="true" name="new_appeal" />
            <p><input type="text" value="<?php echo $current_user->email ?? null ?>" class="w3-input w3-border w3-border-grey w3-hover-opacity w3-round" name="email" placeholder="Your email" required /></p>
            <p><textarea class="w3-input w3-border w3-border-grey w3-hover-opacity w3-round" name="appealbox" placeholder="Why should we reinstate your account?" rows="4" cols="50"></textarea></p>
            <p><input type="submit" value="Appeal" class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo" /></p>
        </form>
    </div>

    <div id="pageTwo" class="w3-row-padding" style="display: none">
        <h2 class="header">Success!</h2>
        <p class="text"></p>
    </div>
</div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php' ?>