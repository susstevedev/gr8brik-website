<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/errors.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/account_settings.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/what_browser.php';

class SessionManager
{
    public $session;

    public static function getSessions(mixed $db, int $userId)
    {
        $stmt = $db->prepare("SELECT * FROM sessions WHERE user = ? ORDER BY timestamp DESC");
        $stmt->execute([$userId]);
        $result = $stmt->get_result();

        $sessionAmount = $result->num_rows;
        $sessions = [];
        $i = 0;

        while ($row = $result->fetch_assoc()) {
            $time = date('Y-m-d H:i:s', $row['timestamp']);
            $time_ago = time_ago($time);
            $time_formatted = date("F j, Y, g:i a", $row['timestamp']);
            $can_revoke = hash_equals(trim($row['id']), hash('sha256', $_SESSION['tokenid']));

            $sessions[$i] = [
                'id' => $row['id'],
                'ip' => $row['login_from'],
                'browser' => $row['user_agent'],
                'time' => $time,
                'time_ago_formatted' => $time_ago,
                'time_formatted' => $time_formatted,
                'can_revoke' => $can_revoke,
            ];

            $i++;
        }
        $result->free();

        return [
            'success' => true,
            'browser' => UA,
            'count' => $sessionAmount,
            'sessions' => $sessions,
        ];
    }

    function setSession($session)
    {
        $this->session = $session;
    }

    function revokeSession()
    {
        $conn = Database::get(DB_NAME);
        $session = $this->session;

        if (!loggedin()) {
            http_response_code(401);
            return ['success' => false, 'error' => "Not authenticated"];
        }

        $check = $conn->prepare("SELECT id FROM sessions WHERE id = ?");
        $check->bind_param("s", $session);
        $check->execute();
        $check->store_result();

        if ($check->num_rows === 0) {
            http_response_code(404);
            return ['success' => false, 'error' => "Session could not be found or selected."];
        }

        if(hash_equals(trim($session), hash('sha256', $_SESSION['tokenid']))) {
            http_response_code(401);
            return ['success' => false, 'error' => "Session is not permitted to be deleted."];
        }

        $stmt = $conn->prepare("DELETE FROM sessions WHERE id = ? LIMIT 1");
        $stmt->bind_param("s", $session);

        if ($stmt->execute()) {
            http_response_code(200);
            return ['success' => true, 'message' => "Session was deleted."];
        } else {
            http_response_code(500);
            return ['success' => false, 'error' => "Could not delete session."];
        }
    }
}

if (isset($_GET['revoke']) && isset($_GET['tokenId'])) {
    $revoke = new SessionManager();
    $tokenId = $_GET['tokenId'];
    $revoke->setSession($tokenId);
    $res = $revoke->revokeSession();
    echo json_encode($res);
    exit;
}

class AccountManager
{
	public static function verifyUser(mixed $db, string $token)
    {
        global $current_user;
        if (!loggedin() || !isset($current_user)) {
            return ['error' => "Please login to verify an account"];
        }

		$check = $db->prepare("SELECT id, verify_token FROM users WHERE verify_token = ? AND verify_token IS NOT NULL AND deactive IS NULL AND suspended = 0");
        $check->bind_param("s", $token);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows === 0) {
            http_response_code(404);
            return ['error' => "Invalid verification token. It's possible that the verification code sent via email was invalid. It's also possible that this verification token is being used by another user."];
        }

		$row = $result->fetch_assoc();
        $userid = $row['id'];
        $stmt = $db->prepare("UPDATE users SET verify_token = NULL WHERE id = ? AND verify_token IS NOT NULL AND deactive IS NULL AND suspended = 0");
        $stmt->bind_param("i", $userid);

        if ($stmt->execute()) {
			return ['success' => "Your account has been verified. You may now continue to use the platform."];
        } else {
            return ['error' => "An unknown error occured. Please try again later."];
        }
    }

	public static function send_verify_email(string $token, string $email, ?string $username = null) {
		require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/phpmailer/Exception.php';
		require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/phpmailer/PHPMailer.php';
		require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/phpmailer/SMTP.php';

		$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";

		$message = "Hi! Thank you for creating an account.\n\nPlease click the link below to verify your email address:\n\n";
		$message .= $protocol . $_SERVER['HTTP_HOST'] . "/acc/verify.php?code=" . $token . "\n\n";
		$message .= 'Note: if you didn\'t request this email, ignore it. If you didn\'t create this account, email us back and we\'ll delete it.';

		$mail = new \PHPMailer\PHPMailer\PHPMailer(true);

		try {
			$mail->isSMTP();

			$mail->Host = 'smtp.gmail.com';
			$mail->SMTPAuth = true;
			$mail->Username = GMAIL_USER;
			$mail->Password = GMAIL_APP_PWD;
			$mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
			$mail->Port = 587;

			$mail->setFrom(DB_MAIL);
			$mail->addAddress($email);

			$mail->Subject = "Email verification";
			$mail->Body = $message;

			$mail->send();
			return true;
		} catch (\PHPMailer\PHPMailer\Exception $e) {
			error_log($mail->ErrorInfo);
			return false;
		}
	}

    public static function send_reset_email(string $token, string $email) {
		require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/phpmailer/Exception.php';
		require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/phpmailer/PHPMailer.php';
		require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/phpmailer/SMTP.php';

		$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";

		$message = "Hi! You recently requested that your password be reset.\n\nPlease click the link below to reset your password:\n\n";
		$message .= $protocol . $_SERVER['HTTP_HOST'] . "/acc/reset_pwd.php?code=" . $token . "\n\n";
		$message .= 'Note: if you didn\'t request this email, ignore it. If you didn\'t create this account, email us back and we\'ll delete it.';

		$mail = new \PHPMailer\PHPMailer\PHPMailer(true);

		try {
			$mail->isSMTP();

			$mail->Host = 'smtp.gmail.com';
			$mail->SMTPAuth = true;
			$mail->Username = GMAIL_USER;
			$mail->Password = GMAIL_APP_PWD;
			$mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
			$mail->Port = 587;

			$mail->setFrom(DB_MAIL);
			$mail->addAddress($email);

			$mail->Subject = "Reset password";
			$mail->Body = $message;

			$mail->send();
			return true;
		} catch (\PHPMailer\PHPMailer\Exception $e) {
			error_log($mail->ErrorInfo);
			return false;
		}
	}
	
	public static function blacklisted(string $value, string $type) {
        $conn = Database::get(DB_NAME);

		switch ($type):
            case 'email':
                $value = hash('sha256', strtolower(trim($value)));
				$sql = "SELECT * FROM blacklist WHERE value = ? AND type = 'email'";
                break;
            case 'name':
                $value = strtolower(trim($value));
				$sql = "SELECT * FROM blacklist WHERE value = ? AND type = 'username'";
                break;
			case 'id':
				$value = (int)$value;
				$sql = "SELECT * FROM blacklist WHERE userid = ?";
				break;
			default:
				break;
		endswitch;

		if($sql !== null) {
			$sql .= ' AND (created_at IS NULL OR created_at <= CURRENT_TIMESTAMP()) 
					AND (ignore_at IS NULL OR ignore_at >= CURRENT_TIMESTAMP()) 
					LIMIT 1';

			$stmt = $conn->prepare($sql);
			if ($stmt) {
				$stmt->bind_param("s", $value);

				if($stmt->execute()) {
					$res = $stmt->get_result();
					$row = $res->fetch_assoc();
					$stmt->close();

					if ($row) {
						$row['reason'] = !empty($row['reason']) ? $row['reason'] : null;
						return $row;
					}
				}
			}
		}

        return false;
    }

    public function login_user($user, $pwd, $remember)
    {
        $conn = Database::get(DB_NAME);
        $remember = ($remember === 'true' || $remember === 1) ? 1 : 0;

        if($remember === 1 && !in_array('site-prefs', Cookie::controls())) {
            http_response_code(400);
            return ['success' => false, 'error' => "Remember me requires site prefs to be enabled. Sorry!"];
        }

        if (empty($user)) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'field_missing', ['email or username'])];
        }

        if (loggedin()) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'authed')];
        }

        $stmt = $conn->prepare("SELECT id, username, email, password, deactive, suspended FROM users WHERE (email = ? OR username = ?) AND (deactive IS NULL OR deactive < NOW() + INTERVAL 14 DAY) LIMIT 1");
        $stmt->bind_param("ss", $user, $user);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        if (!$row) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'bad_password')];
        }

        $db_hashed_pwd = null;
        if (!empty($row['salt'])) {
            if (md5($pwd . $row['salt']) === $row['password']) {
                $db_hashed_pwd = md5($pwd . $row['salt']);
            }
        } elseif (md5($pwd) === $row['password']) {
            $db_hashed_pwd = md5($pwd);
        }

        $correct_pwd = password_verify($pwd, $row['password']) || ($db_hashed_pwd !== null);

        if (!$correct_pwd) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'bad_password')];
        }

        if ($db_hashed_pwd !== null) {
            $new_hash = password_hash($pwd, PASSWORD_DEFAULT);
            $updateStmt = $conn->prepare("UPDATE users SET password = ?, salt = NULL WHERE id = ?");
            $updateStmt->bind_param("si", $new_hash, $row['id']);
            if (!$updateStmt->execute()) {
                return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'bad_password')];
            }
        }

        return $this->login_final($conn, $row, $remember);
    }

    public function register_user($username, $password, $email) 
    {
        $conn = Database::get(DB_NAME);

        $username = urldecode($username ?? '');
        $email = trim($email ?? '');
        $token_raw = bin2hex(random_bytes(32));

        if (empty($password) || empty($email) || empty($username)) {
            http_response_code(400);
            if (empty($password)) {
                return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'field_missing', ['password'])];
            }
            if (empty($email)) {
                return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'field_missing', ['email'])];
            }
            if (empty($username)) {
                return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'field_missing', ['user name'])];
            }
        }

		if (loggedin()) {
            http_response_code(400);
            return ['error' => ErrorRegistry::get('auth_login', 'authed')];
        }

        $usernameutils = new ScreenNameUtils();
        $username_available = $usernameutils->check_username_available($username);
        if (!$username_available['available']) {
            http_response_code(400);
            return ['success' => false, 'error' => $username_available['reason']];
        }

        if (strlen($password) < 8) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'password_short')];
        }

        if (strlen($password) > 128) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'password_long')];
        }

        $password = password_hash($password, PASSWORD_DEFAULT);
        $current_local = strtolower(explode('@', $email)[0]);

        if (str_contains($current_local, '+') || str_contains($current_local, '.') || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'bad_format', ['email'])];
        }

        if (self::blacklisted($email, 'email') !== false) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'field_not_avaliable', ['email'])];
        }

        $sql_check = "SELECT 1 FROM users WHERE email = '$email'";
        $stmt = mysqli_query($conn, $sql_check);

        if (mysqli_num_rows($stmt) > 0) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'field_not_avaliable', ['email'])];
        }

        $insert = self::insert_user($conn, $token_raw, $username, $password, $email, $token_raw, null, null, null, null, null, null);
        if (isset($insert['id'])) {
            if(APP_CONFIG['APP_FEATURES']['SEND_OUTGOING_EMAILS']) {
                self::send_verify_email($token_raw, $email, $username);
            }
            return $this->login_final($conn, $insert, 1);
        } else {
            http_response_code(500);
            return ['success' => false, 'error' => ErrorRegistry::get('db', 'query_fail')];
        }
    }

    public function github_auth($data)
    {
        $conn = Database::get(DB_NAME);

        if (loggedin()) {
            http_response_code(400);
            return ['success' => false, 'error' => "Already logged in"];
        }

        $github_id = trim($data['id'] ?? '');
        $email = trim($data['email'] ?? '');
        $avatar = trim($data['avatar_url'] ?? null);
        $twitter = trim($data['twitter_username'] ?? '');
        $bio = trim($data['bio'] ?? '');

        if (empty($github_id)) {
            http_response_code(400);
            return ['error' => "Invalid github id"];
        }

        $usernameutils = new ScreenNameUtils();
        $username_rand = $usernameutils->generateRandomScreenName();
        $username = preg_replace('/[^A-Za-z0-9._-]/', '', $data['name'] ?? $username_rand);

        //SCENARIO 1 - account is linked
        $stmt = $conn->prepare("SELECT id, username, email, deactive, suspended FROM users WHERE github_id = ? LIMIT 1");
        $stmt->bind_param("s", $github_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        if ($row) {
            return $this->login_final($conn, $row, 0); 
        }

        if (empty($email)) {
            http_response_code(400);
            return ['success' => false, 'error' => "Your github profile must have a verified email."];
        }

        //SCENARIO 2 - account exists but not linked
        $stmt = $conn->prepare("SELECT id, username, email, deactive, suspended FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        if ($row) {
            $stmt_link = $conn->prepare("UPDATE users SET github_id = ? WHERE id = ? AND deactive IS NULL AND suspended = 0");
            $stmt_link->bind_param("si", $github_id, $row['id']);
            if ($stmt_link->execute()) {
                return $this->login_final($conn, $row, 0);
            }
            http_response_code(500);
            return ['success' => false, 'error' => 'Failed to link github auth to your account.'];
        }

        //SCENARIO 3 - account creation
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            return ['success' => false, 'error' => "Invalid email address format"];
        }

        if (self::blacklisted($email, 'email') !== false) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'field_not_avaliable', ['email'])];
        }

        $token_raw = bin2hex(random_bytes(32));

        $insert = self::insert_user($conn, $token_raw, $username, null, $email, $token_raw, $avatar, null, $github_id, $bio, $twitter, null);
        if (isset($insert['id'])) {
            if(APP_CONFIG['APP_FEATURES']['SEND_OUTGOING_EMAILS']) {
                self::send_verify_email($token_raw, $email, $username);
            }
            return $this->login_final($conn, $insert, 1);
        }
    }

    public function google_auth($data)
    {
        $conn = Database::get(DB_NAME);

        if (loggedin()) {
            http_response_code(400);
            return ['success' => false, 'error' => "Already logged in"];
        }

        $google_id = trim($data['id'] ?? '');
        $email = trim($data['email'] ?? '');
        $avatar = trim($data['picture'] ?? null);

        if (empty($google_id)) {
            http_response_code(400);
            return ['success' => false, 'error' => "Invalid google id"];
        }

        $usernameutils = new ScreenNameUtils();
        $username_rand = $usernameutils->generateRandomScreenName();
        $username = preg_replace('/[^A-Za-z0-9._-]/', '', $data['name'] ?? $username_rand);

        //SCENARIO 1 - account is linked
        $stmt = $conn->prepare("SELECT id, username, email, deactive FROM users WHERE google_id = ? LIMIT 1");
        $stmt->bind_param("s", $google_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        if ($row) {
            return $this->login_final($conn, $row, 0); 
        }

        if (empty($email) || !$data['verified_email']) {
            http_response_code(400);
            return ['success' => false, 'error' => "Your google profile must have a verified email."];
        }

        //SCENARIO 2 - account exists but not linked
        $stmt = $conn->prepare("SELECT id, username, email, deactive FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        if ($row) {
            $stmt_link = $conn->prepare("UPDATE users SET google_id = ? WHERE id = ? AND deactive IS NULL AND suspended = 0");
            $stmt_link->bind_param("si", $google_id, $row['id']);
            if ($stmt_link->execute()) {
                return $this->login_final($conn, $row, 0);
            }
            http_response_code(500);
            return ['success' => false, 'error' => 'Failed to link google auth to your account.'];
        }

        //SCENARIO 3 - account creation
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            return ['success' => false, 'error' => "Invalid email address format"];
        }

        if (self::blacklisted($email, 'email') !== false) {
            http_response_code(400);
            return ['success' => false, 'error' => ErrorRegistry::get('auth_login', 'field_not_avaliable', ['email'])];
        }

        $token_raw = bin2hex(random_bytes(32));

        $insert = self::insert_user($conn, $token_raw, $username, null, $email, $token_raw, $avatar, $google_id, null, null, null, null);
        if (isset($insert['id'])) {
            if(APP_CONFIG['APP_FEATURES']['SEND_OUTGOING_EMAILS']) {
                self::send_verify_email($token_raw, $email, $username);
            }
            return $this->login_final($conn, $insert, 1);
        }
    }

    public function insert_user(mixed $conn, ?string $blog_id, ?string $username, ?string $pwd, ?string $email, ?string $verifyToken, ?string $avatar, ?string $google, ?string $github, ?string $bio, ?string $twitter, ?string $display) {
        try {
            $conn->begin_transaction();

            $sql1 = "INSERT INTO users (blog_user_id, username, password, email, age, verify_token, github_id, google_id) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP(), ?, ?, ?)";
            $stmt1 = $conn->prepare($sql1);
            $stmt1->bind_param("sssssss", $blog_id, $username, $pwd, $email, $verifyToken, $github, $google);
            $stmt1->execute();
            $new_userid = $conn->insert_id;
            $stmt1->close();

            $sql2 = "INSERT INTO user_profiles (userid, picture, twitter, private_profile, description) VALUES (?, ?, ?, 1, ?)";
            $stmt2 = $conn->prepare($sql2);
            $stmt2->bind_param("isss", $new_userid, $avatar, $twitter, $bio);
            $stmt2->execute();
            $stmt2->close();

            $conn->commit();

            $result = $conn->query("SELECT id, username, email, password, deactive, suspended FROM users WHERE id = {$new_userid} LIMIT 1");
            $row = $result->fetch_assoc();
            return $row;
        } catch (\Throwable $th) {
            $conn->rollback();
            return ['error' => $th->getMessage()];
        }
    }

    public function login_final(mixed $conn, ?array $row, ?bool $remember) {
        $userid = $row['id'];
        $login_from = $_SERVER['REMOTE_ADDR'];
        $user_agent = htmlspecialchars($_SERVER['HTTP_USER_AGENT']);
        $user_agent = get_browser_name($user_agent) . ", " . get_system_name($user_agent);
        $time = time();
        $token_raw = bin2hex(random_bytes(32));
        $token_hashed = hash('sha256', $token_raw);

		if((bool)$row['suspended'] === true) {
			$isBanned = self::blacklisted($userid, 'id');
			if ($isBanned !== false) {
				http_response_code(500);
				$until = isset($isBanned['ignore_at']) ? 'until ' . $isBanned['ignore_at'] : 'indefinitely';
				$reason = isset($isBanned['reason']) ? $isBanned['reason'] : null;
				$text = "Your account has been suspended by an administrator " . $until . ".";

				if($reason) {
					$text .= " The reason provided by an administrator is as follows:";
				}

				return [
					'success' => false,
					'title' => 'Account suspension',
					'popup' => $text,
					'error' => false,
					'extras' => $reason,
					'links' => [
						'btn_cancel' => 'Okay',
						'btn' => 'Appeal',
						'goto' => '/appeal.php',
					],
				];
			}
		}

        if (!empty($row['deactive']) || (bool)$row['suspended'] === true) {
            $stmt = $conn->prepare("INSERT INTO sessions (id, login_from, user_agent, user, timestamp, remember) VALUES (?, ?, ?, ?, ?, 0)");
            $stmt->bind_param("sssii", $token_hashed, $login_from, $user_agent, $userid, $time);

            if ($stmt->execute()) {
                http_response_code(500);
                return [
                    'success' => false,
                    'title' => 'Account reactivation',
                    'popup' => "Do you want to reactivate your account?",
                    'error' => false,
                    'extras' => false,
                    'links' => [
                        'btn_cancel' => 'Cancel',
                        'btn' => 'Reactivate',
                        'goto' => "/acc/index.php?reactive=true&token=" . $token_raw,
                    ],
                ];
            } else {
                http_response_code(500);
                return ['success' => false];
            }
        }

        $sessionStmt = $conn->prepare("INSERT INTO sessions (id, login_from, user_agent, user, timestamp, remember) VALUES (?, ?, ?, ?, ?, ?)");
        $sessionStmt->bind_param("sssiii", $token_hashed, $login_from, $user_agent, $userid, $time, $remember);

        if ($sessionStmt->execute()) {
            session_regenerate_id(true);
            $_SESSION['userid'] = $userid;
            $_SESSION['tokenid'] = $token_raw;

            if ($remember === 1) {
                setcookie('token', $token_raw, [
                    'expires' => $time + (60 * 60 * 24 * 30), //30 days
                    'path' => '/',
                    'secure' => true,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            } else {
                setcookie('token', '', [
                    'expires' => time() - 3600,
                    'path' => '/'
                ]);
            }

            return ['success' => true, 'sid' => $token_raw, 'href' => "/acc/creations?sid={$token_raw}", 'ajax_href' => '/ajax/user?ajax=true'];
        }
    }

    public function forgot_pwd(mysqli $conn, string $email) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['error' => "Invalid email address format"];
        }

        if ($email) {
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND verify_token IS NULL AND deactive IS NULL");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();

            if ($user) {                    
                $stmt = $conn->prepare("DELETE FROM pwd_resets WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $stmt->close();

                $token = bin2hex(random_bytes(32)); 
                $token_hash = hash('sha256', $token);
                $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));

                $stmt = $conn->prepare("INSERT INTO pwd_resets (email, token, expires) VALUES (?, ?, ?)");
                $stmt->bind_param("sss", $email, $token_hash, $expiry);
                $stmt->execute();
                $stmt->close();

                self::send_reset_email($token, $email);
            }
        }
        return ['success' => true, 'message' => 'If an account with that email exists, a reset link has been sent.'];
    }

    public function reset_pwd(mysqli $conn, string $token) {
        if (empty($token)) {
            return ['success' => false, 'error' => 'Invalid token'];
        }

        $hash = hash('sha256', $token);

        $stmt = $conn->prepare("SELECT email FROM pwd_resets WHERE token = ? AND expires > NOW()");
        $stmt->bind_param("s", $hash);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return ['success' => false, 'error' => 'Invalid token'];
        }

        return ['success' => true, 'email' => $row['email']];
    }

    public function change_pwd(mysqli $conn, string $pwd, string $token) {
        $token_check = self::reset_pwd($conn, $token);
        if (!$token_check['success']) {
            return ['success' => false, 'error' => "Invalid reset token"];
        }
        $email = $token_check['email'];

        if (strlen($pwd) < 8) {
            return ['success' => false, 'error' => 'Password must be at least 8 characters long'];
        }

        $stmt = $conn->prepare("SELECT password FROM users WHERE email = ? AND deactive IS NULL");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $hash = $result->fetch_assoc()['password'] ?? null;
        $stmt->close();

        if ($hash && self::reset_pwd($conn, $token)) {
            $new = password_hash($pwd, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ?, salt = NULL WHERE email = ? AND deactive IS NULL");
            $stmt->bind_param("ss", $new, $email);

            if ($stmt->execute()) {
                $stmt->close();

                $stmt = $conn->prepare("DELETE FROM pwd_resets WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $stmt->close();

                return ['success' => true, 'message' => 'Your password was updated successfully.'];
            } else {
                return ['success' => false, 'error' => "An unknown error occured while changing password."];
            }
        } else {
            return ['success' => false, 'error' => "User not found"];
        }
    }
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

    if ($_GET['authtype'] === 'github') {
        $client_id = GITHUB_CLIENT_ID;
        $redirect_uri = 'http://' . $_SERVER['HTTP_HOST'] . '/ajax/auth.php?github_callback=true';
        $scope = 'user:email';
        $state = $_SESSION['oauth_state'];

        $auth_url = 'https://github.com/login/oauth/authorize?' . http_build_query([
            'client_id' => $client_id,
            'redirect_uri' => $redirect_uri,
            'scope' => $scope,
            'state' => $state
        ]);

        header('Location: ' . $auth_url);
        exit;
    } else if($_GET['authtype'] === 'google') { 
        $client_id = GOOGLE_CLIENT_ID;
        $redirect_uri = 'http://' . $_SERVER['HTTP_HOST'] . '/ajax/auth.php?google_callback=true';
        $state = $_SESSION['oauth_state'];

        $auth_url = "https://accounts.google.com/o/oauth2/auth?" . http_build_query([
            'client_id'     => $client_id,
            'redirect_uri'  => $redirect_uri,
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'access_type'   => 'online',
            'state' => $state
        ]);

        header('Location: ' . $auth_url);
        exit;
    } else {
        echo "Please provide an auth type";
        exit;
    }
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
        if(loggedin()) {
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