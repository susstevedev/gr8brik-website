<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/account_settings.php';

if(loggedin()) {
    header('Location: index.php');
}

$rand_username = UsernameUtils::random_username();
?>
<?php
    $pageTitle = "Register";
    $pageCanonical = '/acc/register.php';
    $pageScripts = ['/lib/auth.js'];
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';

    include '../navbar.php';
    include 'panel.php';
?>

    <div id="ajax-error" class="w3-red w3-padding w3-panel w3-round w3-border w3-border-pink"></div>

    <h2>Create Account</h2>
    <form id="registerForm" action="" method="POST" class="w3-container">
        <p>Already have an account? <a href="login">Login</a></p>
        <p><input class="login-input w3-input w3-border" value="<?php echo $rand_username ?>" type="text" name="name" size="50px" placeholder="Unique username that is under 15 characters long"></p>
        <p><input class="login-input w3-input w3-border" type="email" name="mail" size="50px" placeholder="Email address"></p>
        <p><input class="login-input w3-input w3-border" type="password" name="pwd" size="50px" placeholder="Password that is at least 8 characters long"></p>
        <input type="hidden" name="register" value="true" />

        <p>By registering, you are agreeing:</p>
        <ul>
            <li>To our <a href="/terms.php">Terms and Conditions</a>.</li>
            <li>To our <a href="/privacy.php">Privacy Policy</a>.</li>
            <li>To our <a href="/rules">Community Guidelines</a>.</li>
            <li>That you are at least 13 years old or have parental consent to register an account.</li>
            <li>That you do not live in the UK or a province with "age verification" or "data verification" laws.</li>
            <li>That you are not registering an account with a malicious intent</li>
        </ul>
        <button id="registerBtn" name="registerBtn" class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-border w3-border-indigo">Create Account</button>
    </form>

    <p>Or...</p>
    <div id="sso" class="w3-container">
        <a href="/ajax/auth.php?authtype=github" class="w3-btn w3-round w3-padding-small w3-white w3-hover-light-grey w3-border w3-border-grey" id="github" name="github"><i class="fa fa-github-square" aria-hidden="true"></i> Register with github</a>
        <a href="/ajax/auth.php?authtype=google" class="w3-btn w3-round w3-padding-small w3-white w3-hover-light-grey w3-border w3-border-grey" id="google" name="google"><i class="fa fa-google" aria-hidden="true"></i> Register with google</a>
    </div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php' ?>