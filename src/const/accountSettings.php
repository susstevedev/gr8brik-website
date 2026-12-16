<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/errors.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';

$conn = Database::get(DB_NAME);

class UsernameUtils {
    public static function random_username() {
        //horrible names btw
        $words = ['Brick', 'Minifig', 'Stud', 'Stack', 'Baseplate', 'Roadplate', 'Fanatic', 'Craftsman', 'Awesome', 'Great' , 'Master', 'Creator', 'Modeler'];

        $keys = array_rand($words, 2);
        $name = $words[$keys[0]] . $words[$keys[1]] . rand(100, 999);
        return $name;
    }

    public function check_username_available(string $new, ?User $user = null) {
        $new = trim($new);
        $normalized = strtolower($new);

        $reserved_names = [
            'administrator', 
            'admin',
            'susstevedev',
            'the_an0nym',
            'gr8brik'
        ];

        if($user !== null) {
            if($user->verify_token !== null) {
                return ['available' => false, 'reason' => "Please verify your account to change your username."];
            }

            if (!empty($user->changed)) {
                if ((time() - $user->changed) < 86400) {
                    $date = date('F j, Y, g:i a', $user->changed + 86400);
                    return ['available' => false, 'reason' => "Please wait until {$date} to change your username."];
                }
            }

            if($normalized === trim((strtolower($user->username)))) {
                return ['available' => true];
            }
        }

        if(strlen($new) > 18) {
            return ['available' => false, 'reason' => 'Username must be at most 18 characters.'];
        }

        if(strlen($new) < 4) {
            return ['available' => false, 'reason' => 'Username must be at least 4 characters.'];
        }

        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $new)) {
            return ['available' => false, 'reason' => 'Username can only contain letters, numbers, dashes, underscores, and dots.'];
        }

        if(in_array($normalized, $reserved_names)) {
            return ['available' => false, 'reason' => 'This username is unavailable. Please choose another.'];
        }

        $existing_user = User::getUserByName($new);
        if($existing_user !== null && $existing_user->id !== $user?->id) {
            return ['available' => false, 'reason' => 'This username has been taken. Please choose another.'];
        }

        return ['available' => true];
    }
}


// new thingy
class AccountSettings {
    public function username_change(string $new) {
        if(!loggedin()) {
            header("HTTP/1.0 403 Forbidden");
            return ['error' => 'Not authenticated, please sign in using traditional means'];
        }

        global $current_user;

        if(trim((strtolower($new))) === trim((strtolower($current_user->username)))) {
            return ['success' => true, 'message' => false, 'username' => $current_user->username];
        }

        $utils = new UsernameUtils();
        $result = $utils->check_username_available($new, $current_user);
        if (!$result['available']) {
            http_response_code(401);
            return ['success' => false, 'error' => $result['reason']];
        }

        $conn = Database::get(DB_NAME);

        $changed = time();
        $exists_stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
        $exists_stmt->execute([$current_user->id]);
        $exists = $exists_stmt->get_result();

        if($exists->num_rows <= 0) {
            http_response_code(401);
            return ['success' => false, 'error' => ErrorRegistry::get('user', 'not_found')];
        }

        $stmt = $conn->prepare("UPDATE users SET username = ?, changed = ? WHERE id = ?");
        if ($stmt->execute([$new, $changed, $current_user->id])) {
            return ['success' => true, 'message' => 'Your username has been changed.', 'username' => $new];
        }
    }

    public function twitter_change($new) {
        if(!loggedin()) {
            header("HTTP/1.0 403 Forbidden");
            return ['error' => 'Not authenticated, please sign in using traditional means'];
        }

        global $current_user;
        $id = $current_user->id;

        if($current_user->verify_token != NULL) {
            $error_message = "Please verify your account to continue this action.";
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => $error_message];
        }

        if(strlen($new) > 15) {
            $error_message = "The handle of the linked Twitter account can only be 15 characters.";
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => $error_message];
        }

        $conn = Database::get(DB_NAME);

        $stmt_2 = $conn->prepare("UPDATE user_profiles SET twitter = ? WHERE userid = ?");
        $stmt_2->bind_param("ss", $new, $id);
        if ($stmt_2->execute()) {
            return ['success' => 'Your profile has been updated with the new Twitter account.'];
        }
    }

    public function bsky_change($new) {
        if(!loggedin()) {
            header("HTTP/1.0 403 Forbidden");
            return ['error' => 'Not authenticated, please sign in using traditional means'];
        }

        global $current_user;
        $id = $current_user->id;

        $conn = Database::get(DB_NAME);

        if($current_user->verify_token != NULL) {
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => "Please verify your account to continue this action."];
        }

        if(empty($new)) {
            return ['error' => 'The provided handle seems to be empty.'];
        }

        $new = strtolower(trim($new));

        $stmt = $conn->prepare("SELECT 1 FROM user_profiles WHERE bsky = ?");
        $stmt->bind_param("s", $new);
        $stmt->execute();
        $result = $stmt->get_result();

        if($result->num_rows != 0) {
            return ['error' => 'This handle has been choosen by another account.'];
        }

        if(strlen($new) > 253) {
            $error_message = "The handle of the linked Bluesky account cannot be over 253 characters.";
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => $error_message];
        }

        if(strlen($new) < 3) {
            $error_message = "The handle of the linked Bluesky account cannot be under 3 characters.";
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => $error_message];
        }

        $segments = explode('.', $new);
        if (count($segments) < 2) {
            return ['error' => 'The handle include a domain (e.g., bsky.social).'];
        }

        foreach ($segments as $str) {
            if (strlen($str) < 1 || strlen($str) > 63) {
                return ['error' => 'Each part of the handle must be between 1 and 63 characters.'];
            }

            if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $str)) {
                return ['error' => 'Bluesky handle can only contain a-z, 0-9, and hyphens (cannot start or end with a hyphen).'];
            }
        }

        $stmt_2 = $conn->prepare("UPDATE user_profiles SET bsky = ? WHERE userid = ?");
        $stmt_2->bind_param("ss", $new, $id);
        if ($stmt_2->execute()) {
            return ['success' => 'Your profile has been updated with the new Bluesky account.'];
        }
    }

    public function about_change($new) {
        global $current_user;

        if(!loggedin()) {
            header("HTTP/1.0 403 Forbidden");
            return ['error' => 'Not authenticated, please sign in using traditional means'];
        }

        $id = $current_user->id;

        if($current_user->verify_token != NULL) {
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => "Please verify your account to continue this action."];
        }

        // used to be 200
        // 1k as of 1/1/2026
        if(strlen($new) > 1000) {
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => 'About section must be under 1,000 characters.'];
        }

        $conn = Database::get(DB_NAME);
        $stmt_2 = $conn->prepare("UPDATE user_profiles SET description = ? WHERE userid = ?");

        $stmt_2->bind_param("si", $new, $id);
        if ($stmt_2->execute()) {
            return ['success' => 'About section was changed successfully!'];
        } else {
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => 'Error changing about section.'];
        }
    }

    public function private_profile() {
        global $current_user;

        $STRINGS = [
            'ING' => [
                0 => 'Privating',
                1 => 'Unprivating',
            ],
            'NOR' => [
                0 => 'Private',
                1 => 'Unprivate',
            ],
            'ED' => [
                0 => 'Privated',
                1 => 'Unprivated',
            ],
            'ERRORS' => [
                0 => 'An error has occured',
                1 => 'Not logged in',
                2 => 'Please verify your account to continue this action.'
            ]
        ];

        if(!loggedin()) {
            http_response_code(401);
            return ['success' => false, 'message' => $STRINGS['ERRORS'][1]];
        }

        $id = $current_user->id;

        if($current_user->verify_token != NULL) {
            http_response_code(401);
            return ['success' => false, 'message' => $STRINGS['ERRORS'][2]];
        }

        $upd = $current_user->private_profile ? 0 : 1;
        $anti = $current_user->private_profile ? 1 : 0;

        $conn = Database::get(DB_NAME);
        $stmt = $conn->prepare("UPDATE user_profiles SET private_profile = ? WHERE userid = ?");

        $stmt->bind_param("ii", $upd, $id);
        if ($stmt->execute()) {
            return ['success' => true, 'message' => "Your page has been {$STRINGS['ED'][$anti]}", 'text' => "{$STRINGS['NOR'][$upd]} Page"];
        } else {
            http_response_code(500);
            return ['success' => false, 'message' => "Error {$STRINGS['ING'][$upd]} page."];
        }
    }

    public function password_change($oldPassword, $newPassword, $confirmPassword) {
        global $current_user;

        $conn = Database::get(DB_NAME);

        if(!loggedin()) {
            header("HTTP/1.0 403 Forbidden");
            return ['error' => 'Not authenticated, please sign in using traditional means.', 'code' => '403', 'version' => 'NEW'];
        }

        $userid = $current_user->id;

        if ($newPassword !== $confirmPassword) {
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => "New passwords do not match"];
        }

        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? AND deactive IS NULL");
        $stmt->execute([$userid]);
        $result = $stmt->get_result();
        $hash = $result->fetch_assoc()['password'] ?? null;
        $stmt->close();

        if ($hash) {
            if (password_verify($oldPassword, $hash)) {
                $newPwd = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ?, salt = NULL WHERE id = ? AND deactive IS NULL");
                $stmt->bind_param("si", $newPwd, $userid);

                if ($stmt->execute()) {
                    header("HTTP/1.0 200 OK");
                    return ['success' => 'Congrats! Your password was updated with success!'];
                } else {
                    header("HTTP/1.0 500 Internal Server Error");
                    return ['error' => "An unknown error occured while changing password."];
                }
            } else {
                header("HTTP/1.0 500 Internal Server Error");
                return ['error' => "Incorrect old password."];
            }
        } else {
            header("HTTP/1.0 500 Internal Server Error");
            return ['error' => "Invalid password hash stored in database."];
        }
    }

    public function mail_change($new, $old) {
        global $current_user;
        $conn = Database::get(DB_NAME);

        if(!loggedin()) {
            return ['success' => false, 'error' => ErrorRegistry::get('auth', 'unauthed')];
        }

        $id = $current_user->id;
        $rand = bin2hex(random_bytes(32));

        if (!filter_var($new, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => ErrorRegistry::get('account_settings', 'email_change_bad_format')];
        }

        $isBanned = User::isBanned($new, 'email');
        if ($isBanned !== false) {
            return ['success' => false, 'error' => ErrorRegistry::get('account_settings', 'email_change_taken')];
        }

        $sql_check = "SELECT 1 FROM users WHERE email = '$new'";
        $stmt = mysqli_query($conn, $sql_check);

        if (mysqli_num_rows($stmt) > 0) {
            return ['success' => false, 'error' => ErrorRegistry::get('account_settings', 'email_change_taken')];
        }

        $sql = "SELECT email FROM users WHERE id = '$id' AND deactive IS NULL";
        $result = $conn->query($sql);
        $row = $result->fetch_assoc();

        if($result->num_rows != 0) {
            if($row['email'] === $old) {
                $sql2 = "UPDATE users SET email = '$new', verify_token = '$rand' WHERE id = '$id' AND deactive IS NULL";
                if(APP_CONFIG['APP_FEATURES']['SEND_OUTGOING_EMAILS']) {
                    $email = AccountManager::send_verify_email($rand, $new);

                    if ($conn->query($sql2) === TRUE && $email) {
                        header("HTTP/1.0 200 OK");
                        return ['success' => 'Email address updated.'];
                    } else {
                        return ['success' => false, 'error' => ErrorRegistry::get('account_settings', 'email_change_failure')];
                    }
                } else {
                    http_response_code(500);
                    return ['success' => false, 'error' => ErrorRegistry::get('account_settings', 'email_change_failure')];
                }
            } else {
                return ['success' => false, 'error' => ErrorRegistry::get('account_settings', 'email_change_not_matching', [htmlspecialchars($old)])];
            }
        } else {
            return ['success' => false, 'error' => ErrorRegistry::get('user', 'not_found')];
        }
    }

    public function link_github_account($userid, $github_id) {
        $conn = Database::get(DB_NAME);
        if (mysqli_connect_errno()) {
            return ['error' => "Database connection failed"];
        }

        if(!loggedin()) {
            header("HTTP/1.0 403 Forbidden");
            return ['error' => 'Not authenticated'];
        }

        $stmt = $conn->prepare("SELECT id FROM users WHERE github_id = ? AND id != ? AND deactive IS NULL LIMIT 1");
        $stmt->bind_param("si", $github_id, $userid);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            return ['error' => "This github account is already linked to another user."];
        }

        $stmt = $conn->prepare("UPDATE users SET github_id = ? WHERE id = ?");
        $stmt->bind_param("si", $github_id, $userid);
        
        if ($stmt->execute()) {
            return ['success' => true];
        } else {
            return ['error' => "Failed to link github account"];
        }
    }

    public function unlink_github_account($userid) {
        $conn = Database::get(DB_NAME);
        if (mysqli_connect_errno()) {
            return ['error' => "Database connection failed"];
        }

        if(!loggedin()) {
            header("HTTP/1.0 403 Forbidden");
            return ['error' => 'Not authenticated'];
        }

        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? AND deactive IS NULL LIMIT 1");
        $stmt->bind_param("i", $userid);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if (empty($user['password'])) {
            return ['error' => "You must set an account password before disconnecting github so you can still log in."];
        }

        $stmt = $conn->prepare("UPDATE users SET github_id = NULL WHERE id = ?");
        $stmt->bind_param("i", $userid);
        
        if ($stmt->execute()) {
            return ['success' => true];
        } else {
            return ['error' => "Failed to unlink github account"];
        }
    }
}
?>