<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';

if (loggedin()) {
    if (isset($_GET['status']) && ($_GET['status'] === 'logout' || $_GET['status'] === 'loggedout')) {
        logout(true);
        exit;
    } else {
        header('Location: /index.php');
        exit;
    }
}
?>
<?php
    $pageTitle = "Login";
    $pageCanonical = '/acc/login.php';
    $pageScripts = ['/lib/auth.js'];
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/includes/header.php';

    include '../navbar.php';
    include 'panel.php';
?>

    <template id="popup-template">
        <div id="popup" class="w3-modal w3-card-2">
            <div class="gr8-theme w3-round w3-light-grey w3-modal-content">
                <header class="w3-container">
                    <span class="popup-close w3-button w3-display-topright">&times;</span>
                    <h2 id="popup-title"></h2>
                </header>

                <div class="w3-container">
                    <p id="popup-text"></p>
                    <p class="w3-hide w3-round w3-padding w3-border w3-border-grey" id="popup-extra"></p>
                    <div class="popup-buttons">
                        <span class="w3-padding-small">
                            <a href="#" class="popup-close cancel-btn w3-btn w3-blue w3-hover-opacity w3-round w3-padding w3-border w3-border-indigo"></a>
                            <a href="#" class="main-btn w3-btn w3-blue w3-hover-opacity w3-round w3-padding w3-border w3-border-indigo"></a>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <div id="popup-template-contain"></div>

    <div id="error" style="display: none;" class="login-input w3-red w3-card-2 w3-padding w3-round"><span class="fa fa-times-circle-o" aria-hidden="true"></span>&nbsp;<span id="error-text"></span></div>
    <h2>Login</h2>

    <div id="loginForm" class="w3-container">
        <p>Don't have an account? <a href="register">Register</a></p>

        <p><input class="login-input w3-input w3-border" type="email" name="mail" size="50px" placeholder="Email or username"></p>
        <p><a href="forgot_pwd">Forgot password?</a></p>
        <p><input class="login-input w3-input w3-border" type="password" name="pwd" size="50px" placeholder="Password"></p>
        
        <p>
            <input type="checkbox" name="remember">
		    <label for="remember">Remember me</label>
        </p>

        <button class="w3-btn w3-blue w3-hover-opacity w3-round-small w3-padding-small w3-border w3-border-indigo" id="loginBtn" name="login">Login</button>
    </div>

    <p>Or...</p>
    <div id="sso" class="w3-container">
        <a href="/ajax/auth.php?authtype=github" class="w3-btn w3-round w3-padding-small w3-white w3-hover-light-grey w3-border w3-border-grey" id="github" name="github"><i class="fa fa-github-square" aria-hidden="true"></i> Login with github</a>
        <a href="/ajax/auth.php?authtype=google" class="w3-btn w3-round w3-padding-small w3-white w3-hover-light-grey w3-border w3-border-grey" id="google" name="google"><i class="fa fa-google" aria-hidden="true"></i> Login with google</a>
    </div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/const/includes/linkbar.php' ?>