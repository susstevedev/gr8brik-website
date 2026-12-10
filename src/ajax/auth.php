<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/auth.php';
$conn = Database::get(DB_NAME);

if (isset($_GET['revoke']) && isset($_GET['tokenId'])) {
    $revoke = new SessionManager();
    $tokenId = $_GET['tokenId'];
    $revoke->setSession($tokenId);
    $res = $revoke->revokeSession();
    echo json_encode($res);
    exit;
}

if (isset($_POST['login'])) {
    $accManager = new AccountManager();

    $identifier = $_POST['mail'] ?? null;
    $pwd = $_POST['pwd'] ?? null;
    $remember = $_POST['remember'] ?? null;

    echo json_encode($accManager->login_user($identifier, $pwd, $remember));
    exit;
}

if (isset($_POST['register'])) {
    $accManager = new AccountManager();

    $username = $_POST['name'] ?? null;
    $pwd = $_POST['pwd'] ?? null;
    $mail = $_POST['mail'] ?? null;

    echo json_encode($accManager->register_user($username, $pwd, $mail));
    exit;
}

if (isset($_POST['forgot_pwd'])) {
    $accManager = new AccountManager();
    $mail = isset($_POST['mail']) ? $_POST['mail'] : null;
    echo json_encode($accManager->forgot_pwd($conn, $mail));
    exit;
}

if (isset($_POST['change_pwd'])) {
    $accManager = new AccountManager();
    $token = isset($_POST['token']) ? $_POST['token'] : null;
    $pwd = isset($_POST['pwd']) ? $_POST['pwd'] : null;

    echo json_encode($accManager->change_pwd($conn, $pwd, $token));
    exit;
}

if (isset($_GET['authtype'])) {
    if (empty($_SESSION['oauth_state'])) {
        $_SESSION['oauth_state'] = bin2hex(random_bytes(16));
    }

    switch ($_GET['authtype']) {
        case 'github':
            $redirect_uri = 'http://' . $_SERVER['HTTP_HOST'] . '/ajax/auth.php?github_callback=true';

            $auth_url = 'https://github.com/login/oauth/authorize?' . http_build_query([
                'client_id' => GITHUB_CLIENT_ID,
                'redirect_uri' => $redirect_uri,
                'scope' => 'user:email',
                'state' => $_SESSION['oauth_state']
            ]);
            break;

        case 'google':
            $redirect_uri = 'http://' . $_SERVER['HTTP_HOST'] . '/ajax/auth.php?google_callback=true';

            $auth_url = "https://accounts.google.com/o/oauth2/auth?" . http_build_query([
                'client_id' => GOOGLE_CLIENT_ID,
                'redirect_uri' => $redirect_uri,
                'response_type' => 'code',
                'scope' => 'openid email profile',
                'access_type' => 'online',
                'state' => $_SESSION['oauth_state']
            ]);

        default:
            http_response_code(400);
            break;
    }

    if(isset($auth_url)) {
        header('Location: ' . $auth_url);
    }

    exit;
}

if (isset($_GET['github_callback']) && isset($_GET['code'])) {
    if (empty($_GET['state']) || empty($_SESSION['oauth_state']) || $_GET['state'] !== $_SESSION['oauth_state']) {
        echo "Invalid state token";
        exit;
    }
    unset($_SESSION['oauth_state']);

    $client_id = GITHUB_CLIENT_ID;
    $client_secret = GITHUB_CLIENT_PWD;
    $code = $_GET['code'];

    $token_url = 'https://github.com/login/oauth/access_token';
    $post_data = [
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'code' => $code
    ];

    $ch = curl_init($token_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
    $response = curl_exec($ch);

    $result = json_decode($response, true);
    $access_token = $result['access_token'] ?? null;
    
    if ($access_token) {
        $ch = curl_init('https://api.github.com/user');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'User-Agent: PHP'
        ]);

        $user_response = curl_exec($ch);
        $user_data = json_decode($user_response, true);

        if (empty($user_data['email'])) {
            $ch = curl_init('https://api.github.com/user/emails');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . $access_token,
                'User-Agent: PHP'
            ]);
            $emails_response = curl_exec($ch);

            $emails = json_decode($emails_response, true);
            if (is_array($emails)) {
                foreach ($emails as $email_record) {
                    if ($email_record['primary'] && $email_record['verified']) {
                        $user_data['email'] = $email_record['email'];
                        break;
                    }
                }
            } else {
                echo "Github account does not have an email address";
                exit;
            }
        }

        $auth = new AccountManager();
        if(loggedin() && isset($current_user)) {
            require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/account_settings.php';

            $account_settings = new AccountSettings();
            $userid = $current_user->id;
            $github_id = $user_data['id'];

            if(empty($current_user->github_id)) {
                $result = $account_settings->link_github_account($userid, $github_id);
            } else {
                $result = $account_settings->unlink_github_account($userid);
            }
        } else {
            $result = $auth->github_auth($user_data);
        }

        if(isset($result['success'])) {
            header('Location: /acc/index.php');
        } else if(isset($result['error'])) {
            echo $result['error'];
        }
        exit;
    }
}

if (isset($_GET['google_callback']) && isset($_GET['code'])) {
    if (empty($_GET['state']) || empty($_SESSION['oauth_state']) || $_GET['state'] !== $_SESSION['oauth_state']) {
        echo "Invalid state token";
        exit;
    }
    unset($_SESSION['oauth_state']);

    $client_id = GOOGLE_CLIENT_ID;
    $client_secret = GOOGLE_CLIENT_SECRET;
    $code = $_GET['code'];
    $redirect_uri = 'http://' . $_SERVER['HTTP_HOST'] . '/ajax/auth.php?google_callback=true';
    $token_uri = 'https://oauth2.googleapis.com/token';

    $token_data = [
        'code'          => $code,
        'client_id'     => $client_id,
        'client_secret' => $client_secret,
        'redirect_uri'  => $redirect_uri,
        'grant_type'    => 'authorization_code'
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $token_uri);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($token_data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    $response = curl_exec($ch);

    $token_response = json_decode($response, true);

    if (!isset($token_response['access_token'])) {
        exit('Failed to obtain access token');
    }

    $access_token = $token_response['access_token'];
    $userinfo_url = 'https://www.googleapis.com/oauth2/v2/userinfo';

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $userinfo_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $access_token
    ]);
    $user_response = curl_exec($ch);
    $user_data = json_decode($user_response, true);

    $auth = new AccountManager();
    if(loggedin()) {
        exit; //todo add linking of existing like github
    } else {
        $result = $auth->google_auth($user_data);
    }

    if(isset($result['success'])) {
        header('Location: /acc/index.php');
    } else if(isset($result['error'])) {
        echo $result['error'];
    }
    exit;
}