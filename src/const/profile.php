<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/auth.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/notifications.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/time.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/toMarkdown.php';

/**
 * Todos:
 * - Probably make UserProfile:get return an stdClass or object, as opposed to an array
 */
class UserProfile {
    /**
     * Returns public user profile
    */
    public static function get(mixed $identifier, mixed $csrf, bool $use_name = true) {
        global $current_user;
        $userid = $current_user->id ?? null;

        if (empty($csrf) || $csrf != $_SESSION['csrf']) {
            return [
                "success" => false,
                "code" => 'csrf_missing',
                "title" => 'Something tech-related',
                "message" => ErrorRegistry::get('auth', 'bad_csrf'),
            ];
        }

        $conn = Database::get(DB_NAME);

        switch ($use_name) {
            case true:
                $usero = User::getUserByName($identifier);
                $profile_id = $usero->id ?? 0;
                break;
            case false:
                $usero = User::getUser($identifier);
                $profile_id = $usero->id ?? (int)$identifier;
                break;
        }

        if(!isset($profile_id)) {
            http_response_code(400);
            return ["success" => false];
        }

        if (!isset($usero)) {
            http_response_code(404);
            return [
                "success" => false,
                "userid" => $profile_id,
                "code" => 'not_found',
                "title" => '404 Not Found',
                "message" => ErrorRegistry::get('user', 'not_found'),
            ];
        }

        if ($usero->suspended || $usero->deactive) {
            $stmt_sus = $conn->prepare("SELECT * FROM user_bans WHERE userid = ? AND (expires IS NULL OR expires >= CURRENT_TIMESTAMP()) AND revoked IS NULL LIMIT 1");
            $stmt_sus->bind_param("i", $profile_id);
            $stmt_sus->execute();
            $result = $stmt_sus->get_result();
            $banrow = $result->fetch_assoc();

            if($banrow) {
                $until = isset($banrow['expires']) ? ('until ' . date("d M Y", strtotime($banrow['expires']))) : 'indefinitely';

                $arr = [
                    "success" => false,
                    "userid" => $profile_id,
                    "code" => 'suspended_profile',
                    "title" => 'Account suspended',
                    "message" => ErrorRegistry::get('user', 'suspended_profile', [$until]),
                ];
            } else {
                http_response_code(410);
                $arr = [
                    "success" => false,
                    "userid" => $profile_id,
                    "code" => 'deactive_profile',
                    "title" => 'Account Deactivated',
                    "message" => ErrorRegistry::get('user', 'deactive_profile'),
                ];
            }

            if(loggedin() && $current_user->admin) {
                $arr['email'] = $usero->email;
            }

            return $arr;
        }

        $bsky = $usero->profile->bsky ?? null;
        $is_blocking = false;
        $is_following = false;
        $is_me = false;
        $is_admin = false;
        $is_private = $usero->profile->private_profile ?? false;

        if(loggedin()) {
            $blocks = User::isBlocking($profile_id);

            if($blocks && is_array($blocks)) {
                if($blocks['type'] !== 'you') {
                    $reason = $blocks['message'];

                    http_response_code(403);
                    return [
                        "success" => false,
                        "userid" => $profile_id,
                        "code" => 'user_blocking',
                        "title" => 'User blocked you',
                        "message" => $reason,
                    ];
                } else {
                    $is_blocking = true;
                }
            }

            $stmt = $conn->prepare("SELECT COUNT(*) as following FROM follow WHERE userid = ? AND profileid = ?");
            $stmt->bind_param("ii", $userid, $profile_id);
            $stmt->execute();
            $is_following = $stmt->get_result()->fetch_assoc()['following'];
            $stmt->close();

            if((int)$userid === (int)$profile_id) {
                $is_me = true;
            }

            if($current_user->admin) {
                $adm_email = isset($usero->email) ? htmlspecialchars($usero->email) : '';
                $is_admin = true;
            }
        }

        if(!$is_me && !$is_admin && !$is_following && $is_private) {
            http_response_code(403);

            return [
                "success" => false,
                "userid" => $profile_id,
                "code" => 'profile_private',
                "title" => 'Profile private',
                "message" => ErrorRegistry::get('user', 'private_profile') . '<br />' . ErrorRegistry::get('user', 'private_profile_detailed'),
            ];
        }

        $counts = self::userStats($profile_id);

        $data = [
            'success' => true,
            'userid' => $profile_id,
            'username' => htmlspecialchars($usero->username ?? ''),
            'url' => '/@' . urlencode($usero->username ?? ''),
            'emailverified' => is_null($usero->verify_token),
            'google' => !is_null($usero->google_id),
            'github' => !is_null($usero->github_id),
            'admin' => $usero->admin ?? false,
            'description' => isset($usero->profile->description) ? Formatter::render($usero->profile->description) : '',
            'badge' => (bool)$usero->profile->verified_badge ?? false,
            'twitter' => isset($usero->profile->twitter) ? htmlspecialchars($usero->profile->twitter) : '',
            'bsky' => $bsky,
            'created' => isset($usero->age) ? $usero->age : '',
            'created_formatted' => isset($usero->age) ? time_ago($usero->age) : '',
            'picture' => htmlspecialchars($usero->profile->picture ?? '/img/no_image.png'),
            'banner' => isset($usero->profile->banner) ? htmlspecialchars($usero->profile->banner) : null,
            'stats' => $counts,
            'is_following' => (bool)$is_following,
            'is_blocking' => (bool)$is_blocking,
            'is_private' => (bool)$is_private,
            'message' => false,
        ];

        if($is_admin) {
            $data['email'] = $adm_email ?? null;
        }

        return $data;
    }

    private static function userStats(int $userId) {
        $con_user = Database::get(DB_NAME2);
        $con_cre = Database::get(DB_NAME2);
        $con_forum = Database::get(DB_NAME3);

        $stmt = $con_cre->prepare("SELECT COUNT(*) as all_models FROM model WHERE user = ? AND removed = 0 AND visibility = 'public'");
        $stmt->execute([$userId]);
        $counts['creation_count'] = $stmt->get_result()->fetch_assoc()['all_models'] ?? 0;
        $stmt->close();

        $stmt = $con_cre->prepare("SELECT SUM(views) as total_views FROM model WHERE user = ? AND removed = 0 AND visibility = 'public'");
        $stmt->execute([$userId]);
        $counts['views'] = $stmt->get_result()->fetch_assoc()['total_views'] ?? 0;
        $stmt->close();

        $stmt = $con_cre->prepare("SELECT SUM(likes) as total_likes FROM model WHERE user = ? AND removed = 0 AND visibility = 'public'");
        $stmt->execute([$userId]);
        $counts['likes'] = $stmt->get_result()->fetch_assoc()['total_likes'] ?? 0;
        $stmt->close();

        $stmt = $con_user->prepare("SELECT COUNT(*) as following FROM follow WHERE profileid = ?");
        $stmt->execute([$userId]);
        $counts['followers'] = $stmt->get_result()->fetch_assoc()['following'] ?? 0;
        $stmt->close();

        $stmt = $con_user->prepare("SELECT COUNT(*) as following FROM follow WHERE userid = ?");
        $stmt->execute([$userId]);
        $counts['following'] = $stmt->get_result()->fetch_assoc()['following'] ?? 0;
        $stmt->close();

        $stmt = $con_forum->prepare("SELECT COUNT(*) as reply_count FROM messages WHERE userid = ? AND deleted_at IS NULL");
        $stmt->execute([$userId]);
        $counts['forum_posts'] = $stmt->get_result()->fetch_assoc()['reply_count'] ?? 0;
        $stmt->close();

        return $counts;
    }
}

/**
 * User related interactions (blocking, following, etc)
 */
class UserInteractions {
    public int $userid;
    public object $current_user;
    public mysqli $conn;

    public function __construct() {
        global $current_user;

        if(!loggedin() || !isset($current_user)) {
            return;
        }

        $this->userid = $current_user->id;
        $this->current_user = $current_user;
        $this->conn = Database::get(DB_NAME);
    }

    /**
     * Follows a user
     */
    public function followUser(int $profile_id) {
        $error_title = 'Follow user';

        if(!loggedin()) {
            $error = ErrorRegistry::get('auth', 'unauthed');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!($profile_id)) {
            $error = ErrorRegistry::get('user', 'not_found');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        $time = time();

        if((int)$this->userid === $profile_id) {
            $error = ErrorRegistry::get('profile_follow', 'self_follow');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if($this->current_user->verify_token !== NULL) {
            $error = ErrorRegistry::get('auth', 'unverified');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($error)) {
            $sql_follow = "INSERT INTO follow (userid, profileid, date) VALUES (?, ?, ?)";
            $stmt_follow = $this->conn->prepare($sql_follow);
            $stmt_follow->bind_param("iii", $this->userid, $profile_id, $time);
            $result = $stmt_follow->execute();

            $notification = new Notifications($this->conn);
            $notification->subscribe($this->userid, 'follow', $profile_id);
            $notification->notify_subscribers('follow', $profile_id, $this->userid);

            if ($result) {
                $stmt_follow->close();

                $message = "Followed this user with success";
                return [
                    'success' => true,
                    'message' => $message,
                    'title' => 'Success!'
                ];
            } else {
                $error = ErrorRegistry::get('profile_follow', 'generic');
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            }
        }
    }

    /**
     * Unfollows a user
     */
    public function unfollowUser(int $profile_id) {
        $error_title = 'Unfollow user';

        if(!loggedin()) {
            $error = ErrorRegistry::get('auth', 'unauthed');;
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!$profile_id) {
            $error = ErrorRegistry::get('user', 'not_found');;
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if($this->current_user->verify_token !== NULL) {
            $error = ErrorRegistry::get('auth', 'unverified');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($error)) {
            $sql_follow = "DELETE FROM follow WHERE userid = ? AND profileid = ?";
            $stmt_follow = $this->conn->prepare($sql_follow);
            $stmt_follow->bind_param("ii", $this->userid, $profile_id);
            $result = $stmt_follow->execute();

            $notification = new Notifications($this->conn);
            $notification->remove_subscriber('follow', $profile_id, $this->userid);

            if ($result) {
                $stmt_follow->close();

                $message = "Unfollowed this user with success";
                return [
                    'success' => true,
                    'message' => $message,
                    'title' => 'Success!'
                ];
            } else {
                $error = ErrorRegistry::get('profile_follow', 'generic_unfollow');
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            }
        }
    }

    /**
     * Blocks a user
     */
    public function blockUser(int $profile_id) {
        $error_title = 'Block user';
        $time = time();

        if(!loggedin()) {
            $error = ErrorRegistry::get('auth', 'unauthed');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!$profile_id) {
            $error = ErrorRegistry::get('auth', 'unverified');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if((int)$this->userid === $profile_id) {
            $error = ErrorRegistry::get('profile_block', 'self_block');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if($this->current_user->verify_token !== NULL) {
            $error = ErrorRegistry::get('auth', 'unverified');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($error)) {
            $sql_follow = "DELETE FROM follow WHERE userid = ? AND profileid = ?";
            $stmt_follow = $this->conn->prepare($sql_follow);
            $stmt_follow->bind_param("ii", $this->userid, $profile_id);
            $result = $stmt_follow->execute();

            if ($result) {
                $stmt_follow->close();

                $sql_block = "INSERT INTO user_blocks (userid, profileid, date) VALUES (?, ?, ?)";
                $stmt_block = $this->conn->prepare($sql_block);
                $stmt_block->bind_param("iii", $userid, $profile_id, $time);
                $result = $stmt_block->execute();
                $stmt_block->close();

                if ($result) {
                    $message = "Blocked this user with success";
                    return [
                        'success' => true,
                        'message' => $message,
                        'title' => 'Success!'
                    ];
                } else {
                    $error = ErrorRegistry::get('profile_block', 'generic');
                    return [
                        'success' => true,
                        'message' => $error,
                        'title' => 'Success!'
                    ];
                }
            } else {
                $error = ErrorRegistry::get('profile_follow', 'generic_unfollow');
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            }
        }
    }

    /**
     * Unblocks a user
     */
    public function unblockUser(int $profile_id) {
        $error_title = 'Unblock user';

        if(!loggedin()) {
            $error = ErrorRegistry::get('auth', 'unauthed');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!$profile_id) {
            $error = ErrorRegistry::get('user', 'not_found');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if($this->current_user->verify_token !== NULL) {
            $error = ErrorRegistry::get('auth', 'unverified');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($error)) {
            $sql_follow = "DELETE FROM user_blocks WHERE userid = ? AND profileid = ?";
            $stmt_follow = $this->conn->prepare($sql_follow);
            $stmt_follow->bind_param("ii", $this->userid, $profile_id);
            $result = $stmt_follow->execute();

            if ($result) {
                $stmt_follow->close();

                $message = "Unblocked this user with success";
                return [
                    'success' => true,
                    'message' => $message,
                    'title' => 'Success!'
                ];
            } else {
                $error = ErrorRegistry::get('profile_block', 'generic_unblock');
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            }
        }
    }
}

/**
 * UserInteractions but for site admins, basically
 */
class UserAdmin {
    public int $userid;
    public object $current_user;
    public mysqli $conn;

    public function __construct() {
        global $current_user;

        if(!loggedin() || !isset($current_user)) {
            return;
        }

        if(!$current_user->admin) {
            return;
        }

        $this->userid = $current_user->id;
        $this->current_user = $current_user;
        $this->conn = new mysqli(DB_SERVER, DB_USER, DB_PASSWORD, DB_NAME);
    }

    /**
     * Warns a user
     */
    public function warnUser(int $profile_id, string $reason) {
        $error_title = 'Warn user';

        if(!loggedin()) {
            $error = "Please login to warn this user";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($this->current_user) || !$this->current_user->admin || $this->current_user->verify_token !== NULL) {
            $error = "An authentication error has occurred";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!$profile_id) {
            $error = "No user found";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        $time = time();
        $reason = isset($reason) ? $reason : null;

        if((int)$this->userid === $profile_id) {
            $error = "You cannot warn yourself";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!$reason) {
            $error = "No reason has been provided";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($error)) {
            $sql_warn = "INSERT INTO warnings (user, reason, timestamp) VALUES (?, ?, ?)";
            $stmt_warn = $this->conn->prepare($sql_warn);
            $stmt_warn->bind_param("iii", $profile_id, $reason, $time);
            $result = $stmt_warn->execute();

            if ($result) {
                $stmt_warn->close();

                $message = "Warned this user with success";
                return [
                    'success' => true,
                    'message' => $message,
                    'title' => 'Success!'
                ];
            } else {
                $error = "An error occured while warning this user";
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            }
        }
    }

    /**
     * Suspends a user, preventing them from using the platform
     */
    public function suspendUser(int $profile_id, bool $ignore, ?string $until, ?string $reason, ?string $note) {
        $error_title = 'Remove user';
        $reason = isset($reason) ? $reason : 'other';
        $note = isset($note) ? $note : null;
        $until = isset($until) ? $until : null;

        if(!loggedin()) {
            $error = "Please login to remove this user";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($this->current_user) || !$this->current_user->admin || $this->current_user->verify_token !== NULL) {
            $error = "An authentication error has occurred";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        } else {
            $me = $this->userid;
        }

        if(!$profile_id) {
            $error = ErrorRegistry::get('user', 'not_found');
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if((int)$this->userid === $profile_id) {
            $error = "You cannot suspend yourself";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if (!empty($until) && !$ignore) {
            $date = new DateTime($until);

            if ($date) {
                $until = $date->format('Y-m-d H:i:s');
            } else {
                $error = "Bad value for until";
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            }
        } else {
            $until = null;
        }

        if(!isset($error)) {
            $stmt_block = $this->conn->prepare("INSERT INTO user_bans (userid, banned_by, reason, note, created, expires) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP(), ?)");
            $stmt_block->bind_param("iisss", $profile_id, $me, $reason, $note, $until);
            $result_block = $stmt_block->execute();
            $stmt_block->close();

            if(!$result_block) {
                $error = "Couldn't suspend this user at this time";
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            } else {
                $queries = [["UPDATE sessions SET timestamp = 0 WHERE user = ?", "i", $profile_id], ["UPDATE users SET suspended = 1 WHERE id = ?", "i", $profile_id]];

                foreach ($queries as [$sql, $type, $id]) {
                    $stmt = $this->conn->prepare($sql);
                    $stmt->bind_param($type, $id);

                    if (!$stmt->execute()) {
                        $stmt->close();

                        return [
                            'success' => false,
                            'message' => "Couldn't log this user out when suspending the account",
                            'title' => $error_title
                        ];
                    }

                    $stmt->close();
                }

                $message = "Suspended this user with success";
                return [
                    'success' => true,
                    'message' => $message,
                    'title' => 'Success!'
                ];
            }
        }
    }

    /**
     * Undoes what suspendUser does
     */
    public function unsuspendUser(int $profile_id) {
        $error_title = 'Unsuspend user';

        if(!loggedin()) {
            $error = "Please login to unsuspend this user";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($this->current_user) || !$this->current_user->admin || $this->current_user->verify_token !== NULL) {
            $error = "An authentication error has occurred";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        $usero = User::getUser($profile_id);

        if(!$usero) {
            $error = "User account does not exist";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        $stmt_follow = $this->conn->prepare("SELECT id FROM user_bans WHERE userid = ? ORDER BY created DESC LIMIT 1");
        $stmt_follow->bind_param("i", $profile_id);
        $stmt_follow->execute();
        $result = $stmt_follow->get_result();

        if($result->num_rows <= 0) {
            $error = "User account is not suspended";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        } else {
            $sus_row_id = $result->fetch_assoc()['id'];
        }

        if(!isset($error)) {
            $queries = [["DELETE FROM user_bans WHERE id = ? LIMIT 1", "i", [$sus_row_id]], ["UPDATE users SET deactive = NULL, suspended = 0 WHERE id = ?", "i", [$profile_id]]];

            foreach ($queries as [$sql, $type, $vals]) {
                $stmt = $this->conn->prepare($sql);
                $stmt->bind_param($type, ...$vals);

                if (!$stmt->execute()) {
                    $stmt->close();

                    return [
                        'success' => false,
                        'message' => "An error occurred while unsuspending this user",
                        'title' => $error_title
                    ];
                }

                $stmt->close();
            }

            $message = "Unsuspended this user with success";
            return [
                'success' => true,
                'message' => $message,
                'title' => 'Success!'
            ];
        }
    }

    /**
     * Blacklists a user's details, preventing them from using the platform
     */
    public function removeUser(int $profile_id, bool $ignore, bool $use_email, ?string $until, ?string $reason, ?string $email) {
        $error_title = 'Remove user';
        $reason = isset($reason) ? htmlentities($reason) : 'banned by admin request';
        $until = isset($until) ? $until : null;

        if(!loggedin()) {
            $error = "Please login to remove this user";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($this->current_user) || !$this->current_user->admin || $this->current_user->verify_token !== NULL) {
            $error = "An authentication error has occurred";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!$profile_id) {
            $error = "No user found";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if((int)$this->userid === $profile_id) {
            $error = "You cannot unremove yourself";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if (!empty($until) && !$ignore) {
            $date = new DateTime($until);

            if ($date) {
                $until = $date->format('Y-m-d H:i:s');
            } else {
                $error = "Invalid ban until date provided by client";
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            }
        } else {
            $until = null;
        }

        if($use_email && !empty($email)) {
            $identifier = hash('sha256', strtolower(trim($email)));
            $type = 'email';
        } else {
            $identifier = $profile_id;
            $type = 'userid';
        }

        if(!isset($error)) {
            $stmt_block = $this->conn->prepare("INSERT IGNORE INTO blacklist (value, type, reason, ignore_at) VALUES (?, ?, ?, ?)");
            $stmt_block->bind_param("ssss", $identifier, $type, $reason, $until);
            $result_block = $stmt_block->execute();
            $stmt_block->close();

            if(!$result_block) {
                $error = "Couldn't ban this user at this time";
                return [
                    'success' => false,
                    'message' => $error,
                    'title' => $error_title
                ];
            } else {
                $queries = [["UPDATE php_sessions SET active = 0 WHERE userid = ?", "i", $profile_id], ["UPDATE sessions SET timestamp = 0 WHERE user = ?", "i", $profile_id], ["UPDATE users SET suspended = 1 WHERE id = ?", "i", $profile_id]];

                if($use_email && !empty($email)) {
                    $queries[] = ["UPDATE users SET deactive = '9999-12-31' WHERE id = ?", "i", $profile_id];
                }

                foreach ($queries as [$sql, $type, $id]) {
                    $stmt = $this->conn->prepare($sql);
                    $stmt->bind_param($type, $id);

                    if (!$stmt->execute()) {
                        $stmt->close();

                        return [
                            'success' => false,
                            'message' => "Couldn't log this user out when banning the account",
                            'title' => $error_title
                        ];
                    }

                    $stmt->close();
                }

                $message = "Blacklisted this user with success";
                return [
                    'success' => true,
                    'message' => $message,
                    'title' => 'Success!'
                ];
            }
        }
    }

    /**
     * Undoes what removeUser does
     */
    public function unblacklistUser(int $profile_id, string $email) {
        $error_title = 'Unblacklist user';

        if(!loggedin()) {
            $error = "Please login to unremove this user";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($this->current_user) || !$this->current_user->admin || $this->current_user->verify_token !== NULL) {
            $error = "An authentication error has occurred";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        $email = hash('sha256', strtolower(trim($email)));
        $usero = User::getUser($profile_id);

        if(!$usero) {
            $error = "User account does not exist";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        $sql_follow = "SELECT id FROM blacklist WHERE (value = ? AND type = 'userid') OR (value = ? AND type = 'email') LIMIT 1";
        $stmt_follow = $this->conn->prepare($sql_follow);
        $stmt_follow->bind_param("ss", $profile_id, $email);
        $stmt_follow->execute();
        $result = $stmt_follow->get_result();

        if($result->num_rows <= 0 || !$usero->suspended) {
            $error = "User account is not blacklisted";
            return [
                'success' => false,
                'message' => $error,
                'title' => $error_title
            ];
        }

        if(!isset($error)) {
            $queries = [["DELETE FROM blacklist WHERE (type = 'userid' AND value = ?) OR (type = 'email' AND value = ?)", "ss", [$profile_id, $email]], ["UPDATE users SET deactive = NULL AND suspended = 0 WHERE id = ?", "i", [$profile_id]]];

            foreach ($queries as [$sql, $type, $vals]) {
                $stmt = $this->conn->prepare($sql);
                $stmt->bind_param($type, ...$vals);

                if (!$stmt->execute()) {
                    $stmt->close();

                    return [
                        'success' => false,
                        'message' => "An error occurred while unblacklisting this user",
                        'title' => $error_title
                    ];
                }

                $stmt->close();
            }

            $message = "Unblacklisted this user with success";
            return [
                'success' => true,
                'message' => $message,
                'title' => 'Success!'
            ];
        }
    }
}

class UserContent {
    public string $creation;
    public string $userid;
    public int $me;

    public function __construct(?int $me = 0, ?int $userid = 0) {
        $this->me = $me;
        $this->userid = $userid;
    }

    public function returnModels($page) {
        $creation_conn = Database::get(DB_NAME2);

        if ($creation_conn->connect_error) {
            return ['success' => false, 'error' => "Database connection failed"];
        }

        if($page < 1) {
            return ['success' => false, 'error' => 'Invalid page number'];
        }

        if (!loggedin()) {
            return ['success' => false, 'error' => "Sign in to view creations of a user"];
        }

        $limit = 9;
        $offset = ($page - 1) * $limit;
        $user = User::getUser($this->userid);

        if(!$user || $user->deactive || $user->suspended) {
            return ['success' => false, 'error' => "What user is this?"];
        }

        if($this->userid != $this->me && !User::isFollowing($this->userid) && User::isPrivate($this->userid)) {
            return ['success' => false, 'error' => "This profile is private."];
        }

        $stmt = $creation_conn->prepare("SELECT id, name, user, date, screenshot, views, likes, replies, feature FROM model WHERE user = ? AND visibility = 'public' AND removed = 0 ORDER BY date DESC LIMIT $limit OFFSET $offset");
        $stmt->bind_param("i", $this->userid);
        $stmt->execute();
        $result = $stmt->get_result();

        $creations = [];
        while ($creation = $result->fetch_assoc()) {
            $creation['username'] = $user->username ?? null;
            $creation['user'] = $this->userid ?? null;

            if (empty($creation['name'])) {
                $creation['name'] = $creation['username'] . "'s creation";
            }

            $creation['date'] = time_ago($creation['date']);

            $truncatedName = htmlspecialchars(substr($creation['name'], 0, 30));
            if (strlen($creation['name']) >= 30) {
                $truncatedName .= '...';
                $creation['name'] = $truncatedName;
            }

            $creations[] = $creation;
        }
        $stmt->close();
        return ['success' => true, 'creations' => $creations];
    }

    public function returnLikedModels($page) {
        $creation_conn = Database::get(DB_NAME2);

		if ($creation_conn->connect_error) {
            return ['success' => false, 'error' => "Database connection failed"];
        }

        if($page < 1) {
            return ['success' => false, 'error' => 'Invalid page number'];
        }

        if (!loggedin()) {
            return ['success' => false, 'error' => "Sign in to view liked creations of a user"];
        }

        $limit = 9;
        $offset = ($page - 1) * $limit;
        $user = User::getUser($this->userid);

        if(!$user || $user->deactive || $user->suspended) {
            return ['success' => false, 'error' => "What user is this?"];
        }

        if($this->userid != $this->me && !User::isFollowing($this->userid) && User::isPrivate($this->userid)) {
            return ['success' => false, 'error' => "This profile is private."];
        }

        $stmt = $creation_conn->prepare('SELECT * FROM votes WHERE user = ? ORDER BY id DESC LIMIT ? OFFSET ?');
        $stmt->bind_param('iss', $this->userid, $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();

        $liked = [];

        $creations = [];
        if ($result->num_rows != 0) {
            while ($row = $result->fetch_assoc()) {
                $liked[] = $row['creation'];
            }

            $stmt2 = $creation_conn->prepare("SELECT id, name, user, date, screenshot, views, likes, replies, feature FROM model WHERE id IN (" . implode(',', $liked) . ") AND visibility = 'public' AND removed = 0 ORDER BY date DESC");
            $stmt2->execute();
            $result2 = $stmt2->get_result();

            if ($result2->num_rows != 0) {
                while ($row2 = $result2->fetch_assoc()) {
                    $model_user_id = $row2['user'] ?? null;
                    $usero = User::getUser($model_user_id);
                    $row2['username'] = $usero->username ?? null;

                    if((User::isPrivate($model_user_id) && !User::isFollowing($model_user_id) && $model_user_id != $this->me)) {
                        continue;
                    }

                    if (empty($row2['name'])) {
                        $row2['name'] = $row2['username'] . "'s creation";
                    }

                    $row2['date'] = time_ago($row2['date']);

                    $row2['name'] = htmlspecialchars(mb_strimwidth($row2['name'], 0, 33, '...'));
                    $creations[] = $row2;
                }
                return ['success' => true, 'creations' => $creations];
            }
        } else {
            return ['success' => false, 'creations' => null, 'error' => 'No creations found for the selected query'];
        }
        return ['success' => false, 'error' => "Couldn't load creations that this user liked"];
    }

    public function returnComments($page) {
        $conn_creations = Database::get(DB_NAME2);
        $conn_forum = Database::get(DB_NAME3);

        $limit = 8;
        $offset = ($page - 1) * $limit;
        $comments_arr = [];

        if ($conn_forum->connect_error) {
            echo $conn_forum->connect_error;
            exit;
        }

        if ($conn_creations->connect_error) {
            echo $conn_creations->connect_error;
            exit;
        }

        if($page < 1) {
            return ['success' => false, 'error' => 'Invalid page number'];
        }

        if (!loggedin()) {
            return ['success' => false, 'error' => "Sign in to view comments of a user"];
        }

        $user = User::getUser($this->userid);

        if(!$user || $user->deactive || $user->suspended) {
            return ['success' => false, 'error' => "What user is this?"];
        }

        if($this->userid != $this->me && !User::isFollowing($this->userid) && User::isPrivate($this->userid)) {
            return ['success' => false, 'error' => "This profile is private."];
        }

        // comments and replies
        $profileid = $this->userid;
        $profile_stmt = $conn_creations->prepare("SELECT id, user, comment, model, date FROM comments WHERE hidden = 0 AND user = ? ORDER BY id DESC LIMIT $limit OFFSET $offset;");
        $profile_stmt->bind_param("s", $profileid);
        $profile_stmt->execute();
        $result = $profile_stmt->get_result();

        while ($comment = $result->fetch_assoc()) {
            $parent = $comment['model'];
            $comment2 = [];

            $stmt = $conn_creations->prepare("SELECT name FROM model WHERE id = ?");
            $stmt->bind_param("i", $parent);
            $stmt->execute();
            $result_parent = $stmt->get_result();

            if($result_parent->num_rows != 0) {
                $parent_name = $result_parent->fetch_assoc()['name'];
                $comment2['parent_name'] = mb_strimwidth($parent_name, 0, 33, '...');
            } else {
                $comment2['parent_name'] = "a model";
            }

            $comment2['type'] = 'model';
            $comment2['id'] = $comment['id'];
            $comment2['username'] = $user->username ?? null;
            $comment2['userid'] = $this->userid ?? null;
            $comment2['content'] = mb_strimwidth($comment['comment'], 0, 33, '...');
            $comment2['parent'] = $parent;
            $comment2['date'] = time_ago(date("D, M d, Y", (int)$comment['date']));

            $comments_arr[] = $comment2;
        }

        $sql = "SELECT id, userid, deleted_at, content, parent, timestamp FROM messages WHERE userid = $profileid AND deleted_at IS NULL AND parent != 0 ORDER BY timestamp DESC LIMIT $limit OFFSET $offset;";
        $result = $conn_forum->query($sql);

        while ($reply = $result->fetch_assoc()) {
            $parent = $reply['parent'];
            $reply2 = [];

            $stmt = $conn_forum->prepare("SELECT title FROM messages WHERE id = ? AND deleted_at IS NULL");
            $stmt->bind_param("i", $parent);
            $stmt->execute();

            $result_parent = $stmt->get_result();
            if($result_parent->num_rows != 0) {
                $parent_name = $result_parent->fetch_assoc()['title'];
                $parent_name = mb_strimwidth($parent_name, 0, 33, '...');
            } else {
                $parent_name = "a forum topic";
            }

            $reply2['type'] = 'forum';
            $reply2['id'] = $reply['id'];
            $reply2['username'] = $user->username ?? null;
            $reply2['userid'] = $this->userid ?? null;
            $reply2['content'] = mb_strimwidth($reply['content'], 0, 33, '...');
            $reply2['parent'] = $parent;
            $reply2['parent_name'] = $parent_name;
            $reply2['date'] = time_ago(date("D, M d, Y", strtotime($reply['timestamp'])));

            $comments_arr[] = $reply2;
        }

        $arr = ['success' => true, 'comments' => $comments_arr];
        return $arr;
    }

    public function returnForums($page) {
        $conn_forum = Database::get(DB_NAME3);

        $limit = 12;
        $offset = ($page - 1) * $limit;

        $posts = [];

        if ($conn_forum->connect_error) {
            echo $conn_forum->connect_error;
            exit;
        }

        if($page < 1) {
            return ['success' => false, 'error' => 'Invalid page number'];
        }

        if (!loggedin()) {
            return ['success' => false, 'error' => "Sign in to forum posts of a user"];
        }

        $user = User::getUser($this->userid);

        if(!$user || $user->deactive || $user->suspended) {
            return ['success' => false, 'error' => "What user is this?"];
        }

        if($this->userid != $this->me && !User::isFollowing($this->userid) && User::isPrivate($this->userid)) {
            return ['success' => false, 'error' => "This profile is private."];
        }

        $profile_stmt = $conn_forum->prepare("SELECT * FROM messages WHERE userid = ? AND (parent = 0 OR parent IS NULL) ORDER BY id DESC LIMIT $limit OFFSET $offset;");
        $profile_stmt->bind_param("s", $this->userid);
        $profile_stmt->execute();
        $result = $profile_stmt->get_result();

        while ($p = $result->fetch_assoc()) {
            $p2 = [];

            $p2['id'] = $p['id'];
            $p2['username'] = $user->username ?? null;
            $p2['userid'] = $this->userid ?? null;
            $p2['title'] = mb_strimwidth($p['title'], 0, 33, '...');
            $p2['date'] = time_ago(date("D, M d, Y", strtotime($p['timestamp'])));

            $posts[] = $p2;
        }

        return ['success' => true, 'posts' => $posts];
    }
}
?>