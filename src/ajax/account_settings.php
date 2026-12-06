<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/errors.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';

$conn = Database::get(DB_NAME);

class ScreenNameUtils {
    public function generateRandomScreenName() {
        $words = ['Brick', 'Minifig', 'Stud', 'Stack', 'Baseplate', 'Roadplate', 'Fanatic', 'Craftsman', 'Awesome', 'Great' , 'Master', 'Creator', 'Modeler'];
        $randomKeys = array_rand($words, 2);
        $randomWord1 = $words[$randomKeys[0]];
        $randomWord2 = $words[$randomKeys[1]];
        $randomNumber = rand(100, 999);

        $randomScreenName = $randomWord1 . $randomWord2 . $randomNumber;
        return $randomScreenName;
    }

    public function check_username_available(string $new) {
		require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/auth.php';
        global $current_user;
        global $conn;

        $reserved_names = array(
            'administrator', 
            'admin',
            'susstevedev',
            'evan',
            'the_an0nym',
            'missbricker',
            'gr8brik'
        );

        if(empty($new) || $new === null) {
            return ['available' => false, 'reason' => 'Please provide a username.'];
        }

        if(loggedin()) {
            if($current_user->verify_token != NULL) {
                return ['available' => false, 'reason' => "Please verify your account to continue this action."];
            }

            if (!empty($current_user->changed ?? 0)) {
                $remaining = $current_user->changed - time();
                if ($remaining < 86400) {
                    return ['available' => false, 'reason' => "You can change your username " . time_ago($remaining)];
                }
            }

            if(trim((strtolower($new))) == trim((strtolower($current_user->username ?? '')))) {
                return ['available' => false];
            }
        }

        if(!ctype_alnum(str_replace(array('-', '_', '.'), '', $new))) {
            return ['available' => false, 'reason' => 'Username cannot contain anything other than A-Z, any number, or dash underscore and dot.'];
        }

        if(strlen($new) > 15) {
            return ['available' => false, 'reason' => 'Username must be at most 15 characters.'];
        }

        if(strlen($new) < 3) {
            return ['available' => false, 'reason' => 'Username must be at least 3 characters.'];
        }

        if(AccountManager::blacklisted($new, 'name') !== false) {
            return ['available' => false, 'reason' => 'This username is unavailable. Please choose another.'];
        }

        $stmt = $conn->prepare("SELECT 1 FROM users WHERE username = ? AND username IS NOT NULL LIMIT 1");
        $stmt->bind_param("s", $new);
        $stmt->execute();
        $result = $stmt->get_result();

        if($result->num_rows !== 0 || in_array($new, $reserved_names)) {
            return ['available' => false, 'reason' => 'This username is unavailable. Please choose another.'];
        }

        return ['available' => true, 'reason' => 'Username is available'];
    }
}

if(isset($_GET['check_username_available'])) {
    $username = urldecode(htmlspecialchars($_GET['username']));
    $utils = new ScreenNameUtils();
    echo json_encode($utils->check_username_available($username));
    exit;
}

// new thingy
class AccountSettings {    
    public function username_change($new) {
        if(!loggedin()) {
            header("HTTP/1.0 403 Forbidden");
            return ['error' => 'Not authenticated, please sign in using traditional means'];
        }

        global $conn;
        global $current_user;
        $id = $current_user->id;

        $utils = new ScreenNameUtils();
        $result = $utils->check_username_available($new);
        if ($result['available'] === '0') {
            header("HTTP/1.0 500 Internal Server Error");
            return ['success' => false, 'error' => $result['reason'], 'http' => http_response_code()];
        }

        $changed = time();
        $exists = $conn->query("SELECT 1 FROM users WHERE id = '$id' AND deactive IS NULL");

        if($exists->num_rows <= 0) {
            http_response_code(401);
            return ['success' => false, 'error' => ErrorRegistry::get('user', 'not_found'), 'http' => http_response_code()];
        }

        $stmt = $conn->prepare("UPDATE users SET username = ?, changed = ? WHERE id = ? AND deactive IS NULL");
        $stmt->bind_param("sis", $new, $changed, $id);
        if ($stmt->execute()) {
            return ['success' => 'Username updated'];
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
            return ['error' => 'This handle has been choosen by another account. Please note that alt accounts are not allowed.'];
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

$account_settings = new AccountSettings();

if(isset($_GET['username_change'])) {
    $username = urldecode(htmlspecialchars($_GET['username']));
    $result = $account_settings->username_change($username);
    echo json_encode($result);
    exit;
}

if(isset($_GET['twitter_change'])) {
    $handle = urldecode(htmlspecialchars($_GET['handle']));
    $result = $account_settings->twitter_change($handle);
    echo json_encode($result);
    exit;
}

if(isset($_GET['bsky_change'])) {
    $handle = urldecode(htmlspecialchars($_GET['handle']));
    $result = $account_settings->bsky_change($handle);
    echo json_encode($result);
    exit;
}

if(isset($_GET['about_change'])){
    $new = urldecode(htmlspecialchars($_GET['description'], ENT_NOQUOTES));
    $result = $account_settings->about_change($new);
    echo json_encode($result);
    exit;
}

if(isset($_POST['private_profile'])){
    $result = $account_settings->private_profile();
    echo json_encode($result);
    exit;
}

if(isset($_POST['change'])) {
    header('Content-Type: application/json');

    $new = urldecode($_POST['n_password']);
    $old = urldecode($_POST['o_password']);
    $confirm = urldecode($_POST['c_password']);

    $result = $account_settings->password_change($old, $new, $confirm);
    echo json_encode($result);
    exit;
}

if(isset($_POST['mail_change'])) {
    header('Content-Type: application/json');

    $new = urldecode($_POST['n_email']);
    $old = urldecode($_POST['o_email']);

    $result = $account_settings->mail_change($new, $old);
    echo json_encode($result);
    exit;
}

if (isset($_POST['picture'])) {
    global $current_user;
    $okay = true;

    if(!loggedin()) {
        $error = 'Not logged in';
        $okay = false;
    }

    if($okay) {
        if ($current_user->verify_token != NULL) {
            $error = "Please verify your account to upload or edit your profile picture.";
            $okay = false;
        }
    }

    if ($okay) {
        if (empty($_FILES['fileToUpload']['tmp_name'])) {
            $error = 'No file selected.';
            $okay = false;
        }
    }

    if ($okay) {
        $mime = mime_content_type($_FILES["fileToUpload"]["tmp_name"]);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'])) {
            $error = "Only JPEG, PNG, GIF, and WEBP files are allowed.";
            $okay = false;
        }

        if ($_FILES["fileToUpload"]["size"] > 5242880 / 2) {
            $error = 'File too large.';
            $okay = false;
        }
    }

    if ($okay) {
        $data = file_get_contents($_FILES["fileToUpload"]["tmp_name"]);
        $image = imagecreatefromstring($data);
        if (!$image) {
            $error = "Invalid image file.";
            $okay = false;
        }
    }

    if($okay) {
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);
    }

    if($okay) {
        $crop_dim = 200;

        $orig_width = imagesx($image);
        $orig_height = imagesy($image);

        $crop_x = ($orig_width - $crop_dim) / 2;
        $crop_y = ($orig_height - $crop_dim) / 2;

        $c_options = [
            'x' => $crop_x,
            'y' => $crop_y,
            'width' => $crop_dim,
            'height' => $crop_dim
        ];

        $image_cropped = imagecrop($image, $c_options);
        if(!$image_cropped) {
            $error = "Image could not be cropped.";
            $okay = false;
        }

        $tiny_image_scale = imagescale($image_cropped, 50, 50);
        if(!$tiny_image_scale) {
            $error = "Smaller image could not be scaled.";
            $okay = false;
        }
    }

    if ($okay) {
        $pfp_id = bin2hex(random_bytes(16));

        $db_pfp = '/acc/users/pfps/' . $pfp_id . '.webp';
        $db_pfp_tiny = '/acc/users/pfps/small/' . $pfp_id . '.webp';

        $upload = "../acc/users/pfps/" . $pfp_id . ".webp";
        $upload_tiny = "../acc/users/pfps/small/" . $pfp_id . ".webp";

        $image_webp = @imagewebp($image_cropped, $upload, 50);
        $tiny_image_webp = @imagewebp($tiny_image_scale, $upload_tiny, 50);

        if ($image_webp && $tiny_image_webp) {
            $conn = Database::get(DB_NAME);

            $stmt = $conn->prepare("UPDATE user_profiles SET picture = ?, picture_small = ? WHERE userid = ?");
            $stmt->bind_param("sss", $db_pfp, $db_pfp_tiny, $id);
            if ($stmt->execute()) {
                http_response_code(200);
                exit(json_encode(['success' => true, 'message' => 'Profile picture updated.', 'image' => $db_pfp]));
            } else {
                http_response_code(500);
                exit(json_encode(['success' => false, 'error' => 'Could not update profile picture row in the database.']));
            }
        } else {
            http_response_code(500);
            exit(json_encode(['success' => false, 'error' => 'Failed to save image.']));
        }
    } else {
        http_response_code(400);
        exit(json_encode(['success' => false, 'error' => $error]));
    }
}

if (isset($_POST['remove_picture'])) {
    $conn = Database::get(DB_NAME);

    if(loggedin() && isset($current_user)) {
        $id = $current_user->id;
        $old_pfp = $_SERVER['DOCUMENT_ROOT'] . $current_user->profile->picture;
        $old_pfp_small = $_SERVER['DOCUMENT_ROOT'] . $current_user->profile->picture_small;

        if (strpos($current_user->profile->picture, '/acc/users/pfps/') !== false && file_exists($old_pfp)) {
            unlink($old_pfp);
        } else {
            http_response_code(400);
            exit(json_encode(['success' => false, 'error' => 'You do not have an uploaded profile image.']));
        }

        if (strpos($current_user->profile->picture_small, '/acc/users/pfps/') !== false && file_exists($old_pfp_small)) {
            unlink($old_pfp_small);
        }

        $stmt = $conn->prepare("UPDATE user_profiles SET picture = NULL, picture_small = NULL WHERE userid = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            http_response_code(200);
            exit(json_encode(['success' => true, 'message' => 'Profile picture removed.', 'image' => '/img/no_image.png']));
        } else {
            http_response_code(500);
            exit(json_encode(['success' => false, 'error' => 'Error removing profile picture. Please try again later.']));
        }
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => ErrorRegistry::get('auth', 'unauthed')]);
        exit;
    }
}

if (isset($_POST['banner'])) {
    $id = $current_user->id ?? 0;
    $uploadOkay = 1;

    if(!loggedin() || !isset($current_user)) {
        http_response_code(500);
        echo json_encode([ 'success' => false, 'error' => ErrorRegistry::get('auth', 'unauthed') ]);
        exit;
    }

    if ($current_user->verify_token !== NULL) {
        http_response_code(401);
        echo json_encode([ 'success' => false, 'error' => ErrorRegistry::get('auth', 'unverified') ]);
        exit;
    }

    if (isset($_POST['deleteBanner'])) {
        $old_banner = $_SERVER['DOCUMENT_ROOT'] . $current_user->banner;

        if (strpos($current_user->banner, '/acc/users/banners/') !== false && file_exists($old_banner)) {
            unlink($old_banner);
        } else {
            http_response_code(400);
            exit(json_encode(['success' => false, 'error' => 'You do not have an uploaded banner image.']));
        }

        $stmt = $conn->prepare("UPDATE user_profiles SET banner = NULL WHERE userid = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            http_response_code(200);
            exit(json_encode(['success' => true, 'message' => 'Profile banner removed.', 'image' => '/img/no_image.png']));
        } else {
            http_response_code(500);
            exit(json_encode(['success' => false, 'error' => 'Error removing profile banner. Please try again later.']));
        }
    } else {
        if (empty($_FILES['fileToUpload']['tmp_name'])) {
            $uploadOkay = 0;
        }

        if ($uploadOkay === 1) {
            if ($_FILES["fileToUpload"]["size"] > 5242880) {
                $uploadOkay = 0;
            }

            if ($uploadOkay === 1) {
                $data = file_get_contents($_FILES["fileToUpload"]["tmp_name"]);
                $image = imagecreatefromstring($data);
                if (!$image) {
                    $uploadOkay = 0;
                }
            }
        }

        if ($uploadOkay === 0) {
            http_response_code(500);
            echo json_encode([ 'success' => false, 'error' => ErrorRegistry::get('account_settings', 'banner_upload_fail') ]);
            exit;
        } else {
            $dir = "../acc/users/banners/";
            $upload = $dir . $id . '..jpg';

            if (imagewebp($image, $upload, 50)) {
                http_response_code(401);
                echo json_encode([ 'success' => true ]);
                exit;
            } else {
                http_response_code(500);
                echo json_encode([ 'success' => false, 'error' => ErrorRegistry::get('account_settings', 'banner_upload_fail') ]);
                exit;
            }
        }
    }
}

if (isset($_POST['logout'])) {
    logout();
}

if (isset($_POST['deactive_account'])) {
    if (!loggedin() || !isset($current_user)) {
        echo json_encode(['success' => false, 'message' => 'Not logged in']);
        exit;
    }

    $_pwd = isset($_POST['password']) ? $_POST['password'] : null;
    $userid = $current_user->id;

    $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? AND deactive IS NULL");
    $stmt->bind_param("i", $userid);
    $stmt->execute();
    $res = $stmt->get_result();
    $hash = $res->fetch_assoc()['password'] ?? null;

    if ($hash && $_pwd && password_verify($_pwd, $hash)) {
        $today = date("Y-m-d H:i:s");

        $stmt = $conn->prepare("UPDATE users SET deactive = ? WHERE id = ? AND deactive IS NULL");
        $stmt->bind_param("si", $today, $userid);

        if ($stmt->execute()) {
            logout();
            echo json_encode(['success' => true, 'url' => '/list.php?status=logout']);
            exit;
        } else {
            echo json_encode(['success' => false, 'message' => ErrorRegistry::get('db', 'query_fail')]);
            exit;
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Incorrect password.']);
        exit;
    }
}
?>