<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';

if (loggedin()) {
    header('Location: /index.php');
    exit;
}
?>
<?php
    $pageTitle = "Forgot password";
    $pageCanonical = '/acc/pwd/forgot.php';
    $pageScripts = ['/lib/auth.js'];
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';

    include '../../navbar.php';
    include '../panel.php';
?>

    <div id="ajax-error" class="w3-red w3-padding w3-panel w3-round w3-border w3-border-pink"></div>

    <h2>Forgot password</h2>
    <p>Enter your email address. After submitting the form, you should recieve and email from <?php echo DB_MAIL ?> with a link to reset your password.</p>

    <form id="forgotForm" action="" method="POST" class="w3-container">
        <input type="hidden" name="forgot_pwd" value="true">

        <p><input class="login-input w3-input w3-border" type="email" name="mail" size="50px" placeholder="Email address"></p>

        <button class="w3-btn w3-round w3-padding-small w3-blue w3-hover-light-grey w3-border w3-border-indigo" id="forgotBtn" name="forgotBtn">Reset</button>
    </form>

    <div id="successForm" style="display: none;" class="w3-container w3-center">
        <h3>Success!</h3>
        <div class="success w3-panel w3-padding w3-green w3-round-small w3-card-2"></div>
    </div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php' ?>