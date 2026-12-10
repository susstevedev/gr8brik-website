<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';

if (loggedin()) {
    header('Location: /index.php');
    exit;
}

if(!isset($_GET['code'])) {
    header('Location: login.php');
    exit;
}
?>
<?php
    $pageTitle = "Change password";
    $pageCanonical = '/acc/pwd/change.php';
    $pageScripts = ['/lib/auth.js'];
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';

    include '../../navbar.php';
    include '../panel.php';
?>

    <div id="ajax-error" class="w3-red w3-padding w3-panel w3-round w3-border w3-border-pink"></div>

    <h2>Change password</h2>
    <form id="changeForm" action="" method="POST" class="w3-container">
        <input type="hidden" name="token" value="<?php echo htmlspecialchars(isset($_GET['code']) ? $_GET['code'] : null) ?>">
        <input type="hidden" name="change_pwd" value="true">

        <p><input class="login-input w3-input w3-border" type="password" name="pwd" size="50px" placeholder="New password"></p>

        <button class="w3-btn w3-round w3-padding-small w3-blue w3-hover-light-grey w3-border w3-border-indigo" id="changeBtn" name="changeBtn">Change</button>
    </form>

    <div id="successForm" style="display: none;" class="w3-container w3-center">
        <h3>Success!</h3>
        <div class="success w3-panel w3-padding w3-green w3-round-small w3-card-2"></div>
    </div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php' ?>