<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/accountSettings.php';
$conn = Database::get(DB_NAME);
$id = $current_user->id ?? null;

if(isset($_GET['check_username_available'])) {
    $username = urldecode($_GET['username']);
    $utils = new UsernameUtils();
    echo json_encode($utils->check_username_available($username));
    exit;
}

$account_settings = new AccountSettings();

if(isset($_POST['username_change'])) {
    $username = urldecode($_POST['username']);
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

    if($okay && isset($image)) {
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);
    }

    if($okay && isset($image)) {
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

    if ($okay && isset($image_cropped) && isset($tiny_image_scale)) {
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

        if ($uploadOkay === 0 || !isset($image)) {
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