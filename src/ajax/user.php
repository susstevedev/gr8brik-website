<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/config.php';
$conn = Database::get(DB_NAME);

if(isset($_GET['ajax'])) {
    error_reporting(0);
}

function login() {
    global $id;
    if (!loggedin()) {
        return false;
    }

    $token_raw = $_SESSION['tokenid'] ?? $_COOKIE['token'] ?? null;
    if (!$token_raw) {
        return false;
    }

    $conn = Database::get(DB_NAME);
    $token_hashed = hash('sha256', $token_raw);

    $session_stmt = $conn->prepare(
        "SELECT s.user AS id, s.timestamp,
        u.username, u.github_id, u.google_id, u.email, u.password, u.alert, u.verify_token, u.admin, u.deactive, u.suspended, u.age, u.changed,
        p.picture, p.picture_small, p.banner, p.twitter, p.bsky, p.private_profile, p.description, p.verified_badge
        FROM sessions s
        LEFT JOIN users u ON u.id = s.user AND u.deactive IS NULL
        LEFT JOIN user_profiles p ON p.userid = s.user
        WHERE s.id = ? LIMIT 1"
    );

    $session_stmt->bind_param("s", $token_hashed);
    $session_stmt->execute();
    $session_res = $session_stmt->get_result();
    $session_row = $session_res->fetch_assoc();
    $session_stmt->close();

    if (!$session_row) {
        unset($_SESSION['tokenid'], $_SESSION['userid'], $_COOKIE['token']);
        return false;
    }

    $id = $session_row['id'] ?? null;

    $profile = [
        'picture' => $session_row['picture'],
        'picture_small' => $session_row['picture_small'],
        'banner' => $session_row['banner'],
        'twitter' => $session_row['twitter'],
        'bsky' => $session_row['bsky'],
        'private_profile' => $session_row['private_profile'],
        'description' => $session_row['description'],
        'verified_badge' => $session_row['verified_badge'],
    ];

    $user = new User($session_row, $profile);

    $user->id = $id;
    $_SESSION['tokenid'] = $token_raw;
    $_SESSION['userid'] = $id;

    return $user;
}

//doing $current_user->username
//is faster than
//doing login()->username
//i think
$current_user = login();

if (loggedin()) {
    $lock_file = __DIR__ . '/.cleanup_lock';

    if (rand(1, 20) <= 1) {
        regenerate_session();
        clearstatcache(true, $lock_file);
    }

    if (!file_exists($lock_file) || (time() - filemtime($lock_file) > 3600)) {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/cleanup.php';
        $cleaner = new Cleaner(Database::get(DB_NAME), Database::get(DB_NAME2), Database::get(DB_NAME3));

        $cleaner->delete_inactive_users();
        $cleaner->delete_old_sessions();
        Cookie::del_old_analytics($conn, 3, 3600);

        @touch($lock_file);
    }
}

/**
 * The, well, "masterclass" of classes. Handles some helpful user/profile related logic to save on code elsewhere.
 */
class User {
    public ?int $id;
    public ?string $email;
    public ?string $github_id;
    public ?string $google_id;
    public ?string $username;
    public ?string $picture;
    public ?string $picture_small;
    public ?string $banner;
    public ?string $description;
    public ?string $twitter;
    public ?string $bsky;
    public ?bool $admin;
    public ?int $alert;
    public ?string $age;
    public ?string $verify_token;
    public ?bool $suspended;
    public ?bool $private_profile;
    public ?string $deactive;
    public ?int $changed;
    public ?object $profile;

    private const FIELDS = [
        'id',
        'email',
        'github_id',
        'google_id',
        'username',
        'picture',
        'picture_small',
        'banner',
        'description',
        'twitter',
        'bsky',
        'admin',
        'alert',
        'age',
        'verify_token',
        'private_profile',
        'suspended',
        'deactive',
        'changed',
    ];

    /**
     * Constuct user from database array using the defined public variables
     * Sets value as null if not found in array
    */
    public function __construct(?array $data = [], ?array $profile = []) {
        foreach (self::FIELDS as $field) {
            $this->$field = $data[$field] ?? null;
        }

        $this->profile = new ProfileUser($data);
        $this->picture ??= $this->email ? $this->gravatar($this->email, 200) : '/img/no_image.png';
        $this->picture_small ??= $this->picture;

        $this->profile->picture ??= $this->gravatar($this->email, 200);
        $this->profile->picture_small ??= $this->gravatar($this->email, 50);
    }

    /**
     * Checks if a users account doesn't exist or is marked for later deletion
     * @deprecated, please check if $usero->deactive is not null instead
     */
    public static function isDeleted(?int $id): bool {
        $conn = Database::get(DB_NAME);

        if (empty($id)) {
            return true;
        }

        $stmt = $conn->prepare("
            SELECT deactive
            FROM users
            WHERE id = ?
        ");

        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res->num_rows === 0) {
            $stmt->close();
            return true; 
        }
        $row = $res->fetch_assoc();
        $stmt->close();

        if (empty($row)) {
            return true;
        }

        if ($row['deactive'] !== null) {
            return true;
        }

        return false;
    }

    /**
     * New method to check exitance of a User in the Database
     * Replaces ::isDeleted
     */
    public static function exists(?User $usero) {
        $conn = Database::get(DB_NAME);

        if (!$usero) {
            return false;
        }

        $stmt = $conn->prepare("SELECT deactive FROM users WHERE id = ?");
        $stmt->bind_param("i", $usero->id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (empty($row) || !empty($row['deactive']) || $row['deactive'] !== null) {
            return false;
        }

        return true;
    }

    /**
     * Check if a users profile is private
     */
    public static function isPrivate(?int $id): bool {
        $conn = Database::get(DB_NAME);

        if (empty($id)) {
            return false;
        }

        $stmt = $conn->prepare("SELECT private_profile FROM user_profiles WHERE userid = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();

        $res = $stmt->get_result();
        $row = $res->fetch_assoc()['private_profile'];
        $stmt->close();

        if ((bool)$row === true) {
            return true;
        }

        return false;
    }

    /**
     * Checks if the current user is being followed by a user OR if a user is following the current user
     */
    public static function isFollowing(?int $id): bool {
        global $current_user;
        $conn = Database::get(DB_NAME);

        if (empty($id) || !loggedin()) {
            return false;
        }

        $me = $current_user->id ?? 0;

        $stmt = $conn->prepare("SELECT 1 FROM follow WHERE (userid = ? AND profileid = ?) OR (profileid = ? AND userid = ?) LIMIT 1");
    	$stmt->bind_param("iiii", $me, $id, $me, $id);
    	$stmt->execute();
    	$res = $stmt->get_result();
    	$stmt->close();

        if ($res->num_rows !== 0) {
            return true;
        }

        return false;
    }

    /**
     * Like self::isFollowing , but AND in the sql query to check if they both follow each other
     */
    public static function areMutuals(?int $id): bool {
        global $current_user;
        $conn = Database::get(DB_NAME);

        if (empty($id) || !loggedin()) {
            return false;
        }

        $me = $current_user->id ?? 0;

        $stmt = $conn->prepare("SELECT 1 FROM follow WHERE (userid = ? AND profileid = ?) AND (profileid = ? AND userid = ?)");
    	$stmt->bind_param("iiii", $me, $id, $me, $id);
    	$stmt->execute();
    	$res = $stmt->get_result();
    	$stmt->close();

        if ($res->num_rows !== 0) {
            return true;
        }

        return false;
    }

    /**
     * Checks if your userID is the same as another
     * @deprecated, just check if $current_user->id is the same as the id, it doesn't take a genius to do that
     */
    public static function isMe(?int $id): bool {
        global $current_user;

        if (empty($id) || !loggedin()) {
            return false;
        }

        $me = (int)$current_user->id ?? 0;

        if ($id === $me || $id == $me) {
            return true;
        }

        return false;
    }

    /**
     * Checks block relations of users
     * Returns false or an array with data
     */
    public static function isBlocking(?int $profileid) {
        global $current_user, $conn;

        if(!loggedin()) {
            return false;
        }

        $you = false;
        $them = false;
        $type = null;
        $userid = $current_user->id ?? 0; //clarification: this is your user id profileid is their userid

        $stmt = $conn->prepare("SELECT userid, profileid, reason FROM user_blocks WHERE (userid = ? AND profileid = ?) OR (userid = ? AND profileid = ?)");
    	$stmt->bind_param("iiii", $userid, $profileid, $profileid, $userid);
    	$stmt->execute();
        $block_result = $stmt->get_result();

        if ($block_result && $block_result->num_rows > 0) {
            $stmt->close();

            while ($row = $block_result->fetch_assoc()) {
                if ($row['userid'] === $userid && $row['profileid'] === $profileid) {
                    $you = true;
                } elseif ($row['userid'] === $profileid && $row['profileid'] === $userid) {
                    $them = true;
                    $reason = $row['reason'] ?? null;
                }
            }

            if ($you && $them) {
                $message = "You blocked this user, and they blocked you.";
                $type = 'both';
            } elseif ($you) {
                $message = "You blocked this user.";
                $type = 'you';
            } elseif ($them) {
                $message = "You're blocked from this user.";
                $type = 'them';
            } else {
                return false;
            }

            return array('message' => $message, 'type' => $type, 'reason' => $reason);
        }

        return false;
    }

    /**
     * Mini version of the ban helper from auth.php
     * I was tired of including it so much
     */
    public static function isBanned(?string $value = null, ?string $type = 'username') {
        if (empty($value)) { return false; }

        $conn = Database::get(DB_NAME);

        if ($type === 'email') {
            $value = hash('sha256', strtolower(trim($value)));
        } elseif ($type === 'username') {
            $value = strtolower(trim($value));
        } elseif ($type !== 'userid') {
            return false;
        }

        $sql = "SELECT * FROM blacklist 
                WHERE value = ? AND type = ? 
                AND (created_at IS NULL OR created_at <= CURRENT_TIMESTAMP()) 
                AND (ignore_at IS NULL OR ignore_at >= CURRENT_TIMESTAMP()) 
                LIMIT 1";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("ss", $value, $type);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();

        $stmt->close();

        if ($row) {
            $row['reason'] = !empty($row['reason']) ? $row['reason'] : null;
            return $row;
        }

        return false;
    }

    /**
     * Like isBanned, but with the User's ID
     * This is helpful if the user has an existing account
     */
    public static function isBannedByID(int $id) {
        $conn = Database::get(DB_NAME);

        $stmt = $conn->prepare("SELECT username, email FROM users WHERE id = ? AND deactive IS NULL");
        $stmt->bind_param("i", $id);

        if(!$stmt->execute()) {
            return false;
        }

        $res = $stmt->get_result();
        $user = $res->fetch_assoc();
        $stmt->close();

        if ($res->num_rows !== 0) {
            $email = strtolower(trim($user['email']));
            $email_hash = hash('sha256', $email);
            $username = strtolower(trim($user['username']));

            $conditions = [
                "(value = ? AND type = 'userid')",
                "(value = ? AND type = 'email')",
                "(value = ? AND type = 'email')",
                "(value = ? AND type = 'username')"
            ];

            $params = [(string)$id, $email, $email_hash, $username];
            $paramTypes = "ssss";

            $sql = "SELECT * FROM blacklist WHERE (" . implode(" OR ", $conditions) . ") 
                    AND (created_at IS NULL OR created_at <= CURRENT_TIMESTAMP()) 
                    AND (ignore_at IS NULL OR ignore_at >= CURRENT_TIMESTAMP()) 
                    LIMIT 1";

            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return false;
            }

            $stmt->bind_param($paramTypes, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res->fetch_assoc();
            $stmt->close();

            if ($row) {
                $row['reason'] = !empty($row['reason']) ? $row['reason'] : null;
                return $row;
            }
        }

        return false;
    }

    /**
     * Grabs and constructs a user object from an ID
     */
    public static function getUser(?int $id = 0) {
        $conn = Database::get(DB_NAME);

        $sql = "SELECT 
                    u.id, u.username, u.github_id, u.google_id, u.email, u.password, 
                    u.alert, u.verify_token, u.admin, u.deactive, u.suspended, u.age, u.changed,
                    p.picture, p.picture_small, p.banner, p.twitter, p.bsky, 
                    p.private_profile, p.description, p.verified_badge
                FROM users u
                LEFT JOIN user_profiles p ON p.userid = ?
                WHERE u.id = ? AND u.deactive IS NULL";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $id, $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            $profile = [
                'picture' => $row['picture'] ?? null,
                'picture_small' => $row['picture_small'] ?? null,
                'banner' => $row['banner'] ?? null,
                'twitter' => $row['twitter'] ?? null,
                'bsky' => $row['bsky'] ?? null,
                'private_profile' => $row['private_profile'] ?? null,
                'description' => $row['description'] ?? null,
                'verified_badge' => $row['verified_badge'] ?? null
            ];

            return new User($row, $profile);
        }

        return null;
    }

    /**
     * Like getUser, but with a name instead of an ID
     */
    public static function getUserByName(?string $username) {
        $conn = Database::get(DB_NAME);

        $sql = "SELECT
                    u.id, u.username, u.github_id, u.google_id, u.email, u.password,
                    u.alert, u.verify_token, u.admin, u.deactive, u.suspended, u.age, u.changed,
                    p.picture, p.picture_small, p.banner, p.twitter, p.bsky,
                    p.private_profile, p.description, p.verified_badge
                FROM users u
                LEFT JOIN user_profiles p ON p.userid = u.id
                WHERE u.username = ? AND u.deactive IS NULL";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            $profile = [
                'picture' => $row['picture'] ?? null,
                'picture_small' => $row['picture_small'] ?? null,
                'banner' => $row['banner'] ?? null,
                'twitter' => $row['twitter'] ?? null,
                'bsky' => $row['bsky'] ?? null,
                'private_profile' => $row['private_profile'] ?? null,
                'description' => $row['description'] ?? null,
                'verified_badge' => $row['verified_badge'] ?? null
            ];

            return new User($row, $profile);
        }

        return null;
    }

    /**
     * Bulk select of users from an array of IDs
     * Outputs an array containing the userid as a key and the user object as a value
     */
    public static function getUsers(?array $ids): array {
        if (empty($ids)) {
            return [];
        }

        $conn = Database::get(DB_NAME);
        $ids = array_unique(array_map('intval', $ids));
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $users = [];
        $final = [];

        $sql = "SELECT
                    u.id, u.username, u.github_id, u.google_id, u.email, u.password,
                    u.alert, u.verify_token, u.admin, u.deactive, u.suspended, u.age, u.changed,
                    p.picture, p.picture_small, p.banner, p.twitter, p.bsky,
                    p.private_profile, p.description, p.verified_badge
                FROM users u
                LEFT JOIN user_profiles p ON p.userid = u.id
                WHERE u.id IN ($placeholders) AND u.deactive IS NULL";

        $stmt = $conn->prepare($sql);
        $types = str_repeat('i', count($ids));
        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($r = $res->fetch_assoc()) {
            $users[$r['id']] = $r;
        }

        foreach ($ids as $id) {
            if(isset($users[$id])) {
                $user = $users[$id] ?? [];

                $profile = [
                    'picture' => $user['picture'] ?? null,
                    'picture_small' => $user['picture_small'] ?? null,
                    'banner' => $user['banner'] ?? null,
                    'twitter' => $user['twitter'] ?? null,
                    'bsky' => $user['bsky'] ?? null,
                    'private_profile' => $user['private_profile'] ?? null,
                    'description' => $user['description'] ?? null,
                    'verified_badge' => $row['verified_badge'] ?? null
                ];

                $usero = new User($user, $profile);
                $final[$id] = $usero;
            }
        }

        $stmt->close();
        return $final;
    }

    /**
     * Constucts a Gravatar image URL from an email
     */
    public static function gravatar(?string $email, ?int $size = 50) {
        if(empty($email)) {
            return null;
        }

        $hash = hash('sha256', strtolower(trim($email)));
        $params = ['s' => $size, 'd' => 'identicon', 'r' => 'pg'];

        return "https://www.gravatar.com/avatar/" . $hash . "?" . http_build_query($params);
    }

    public static function get_badges(User|bool $usero) {
        $strings = "";

        if($usero) {
            if($usero->profile->private_profile) {
                $strings .= '<i class="fa fa-lock w3-text-yellow" title="This user\'s profile has been privated" aria-hidden="true"></i>';
            }

            if($usero->profile->verified_badge) {
                $strings .= " <i class='fa fa-check-circle w3-text-blue' title='This user has been verified as offical & trusted' aria-hidden='true'></i>";
            }

            if($usero->admin) {
                $strings .= " <i class='fa fa-shield w3-text-red' title='This user is a moderator' aria-hidden='true'></i>";
            }
        }

        return $strings;
    }

    /**
     * Check if an account is email verified
     * @deprecated, check if verify_token is null instead
     */
    public static function isVerified() {
        global $current_user;

        if(loggedin()) {
            $id = $current_user->id;

            if($id === null) {
                return false;
            }

            if(self::isDeleted($id)) {
                return false;
            }

            if($current_user->verify_token != null) {
                return false;
            }

            return true;
        } else {
            return false;
        }
    }
}

class ProfileUser {
    public ?string $picture;
    public ?string $banner;
    public ?string $picture_small;
    public ?string $description;
    public ?string $twitter;
    public ?string $bsky;
    public ?bool $private_profile;
    public ?bool $verified_badge;

    private const FIELDS = [
        'picture',
        'picture_small',
        'banner',
        'twitter',
        'bsky',
        'private_profile',
        'description',
        'verified_badge',
    ];

    public function __construct(?array $data = []) {
        foreach (self::FIELDS as $field) {
            $this->$field = $data[$field] ?? null;
        }
    }
}

function get_warn_status() {
    global $current_user;
    $conn = Database::get(DB_NAME);

    if(loggedin()) {
        $id = $current_user->id ?? 0;
		$acc_issue = false;
        $text = false;
        $additional = false;
        $button = "Got it";
        
    	$warning_stmt = $conn->prepare("SELECT * FROM warnings WHERE user = ? AND seen = 0 LIMIT 1");
        $warning_stmt->bind_param("i", $id);
        $warning_stmt->execute();
        $warning_stmt = $warning_stmt->get_result();

        $ban_stmt = $conn->prepare("SELECT * FROM bans WHERE user = ? LIMIT 1");
        $ban_stmt->bind_param("i", $id);
        $ban_stmt->execute();
        $ban_res = $ban_stmt->get_result();

        if($warning_stmt->num_rows != 0) {
            $warning_row = $warning_stmt->fetch_assoc();
        	
        	$acc_issue = true;
        	$text = "Your account has been warned for the following reason:";
            $reason = $warning_row['reason'];
            $additional = false;
        	$button = "Got it";
        }
        
        if ($ban_res->num_rows !== 0) {
       		$ban_data = $ban_res->fetch_assoc();
            if ($ban_data['end_date'] === null || $ban_data['end_date'] >= time()) {
            	$acc_issue = true;
                $text = "Your account has been banned for the following reason:";
                $reason = $ban_data['reason'];
                $additional = "Banned until " . date("M d, Y H:i", $ban_data['end_date']);
                $button = "Logout";
            }
        }
                
        if($acc_issue == true) {
            $json = array(
                'status' => "yes", 
                'text' => htmlspecialchars($text),
                'reason' => htmlspecialchars($reason),
                'additional' => htmlspecialchars($additional),
                'button' => htmlspecialchars($button),
                'success' => true
            );
        } else {
            $json = array(
                'status' => "no",
                'success' => true
            );
        }
        return $json;
    } else {
        $json = array(
            'error' => "Not authenticated",
        	'success' => false
        );
        return $json;
    }
}

function seen_warn_status() {
    global $current_user;

    $conn = Database::get(DB_NAME);
    $id = $current_user->id;

    if(loggedin()) {
        $warning_stmt = $conn->prepare("SELECT * FROM warnings WHERE user = ? AND seen = 1 LIMIT 1");
        $warning_stmt->bind_param("i", $id);
        $warning_stmt->execute();
        $warning_stmt = $warning_stmt->get_result();

        if($warning_stmt->num_rows < 0) {
            return false;
        }

    	$warning_stmt = $conn->prepare("UPDATE warnings SET seen = 1 WHERE user = ?");
        $warning_stmt->bind_param("i", $id);

        if($warning_stmt->execute()) {
            return true;
        }
    }
   	return false;
}

if(basename($_SERVER['PHP_SELF']) === "user.php") {
    if(isset($_GET['get_warn_status'])) {
        header("Content-type: application/json");
        echo json_encode(get_warn_status());
        exit;
    }

    if(isset($_GET['seen_warn_status'])) {
        header("Content-type: application/json");
        echo json_encode(seen_warn_status());
        exit;
    }

    if (isset($_GET['ajax'])) {
        header('Content-type: application/json');

        if(!loggedin()) {
            echo json_encode(['error' => 'User is not authenticated']);
            exit;
        }

        $id = $current_user->id;
        $con_cre = Database::get(DB_NAME2);

        $pic_small = filter_var(($current_user->profile->picture_small ?? null), FILTER_VALIDATE_URL) !== false ? $current_user->profile->picture_small : APP_URL . $current_user->profile->picture_small;
        $pic_large = filter_var(($current_user->profile->picture ?? null), FILTER_VALIDATE_URL) !== false ? $current_user->profile->picture : APP_URL . $current_user->profile->picture;

        $followers_stmt = $conn->prepare("SELECT COUNT(*) as count FROM follow WHERE profileid = ?");
        $followers_stmt->bind_param("i", $id);
        $followers_stmt->execute();
        $res = $followers_stmt->get_result();
        $followers_count = $res->fetch_assoc()['count'] ?? 0;

        $following_stmt = $conn->prepare("SELECT COUNT(*) as count FROM follow WHERE userid = ?");
        $following_stmt->bind_param("i", $id);
        $following_stmt->execute();
        $res = $following_stmt->get_result();
        $following_count = $res->fetch_assoc()['count'] ?? 0;

        $creations_stmt = $con_cre->prepare("SELECT COUNT(*) as count FROM model WHERE user = ? AND removed = 0");
        $creations_stmt->bind_param("i", $id);
        $creations_stmt->execute();
        $res = $creations_stmt->get_result();
        $creations_count = $res->fetch_assoc()['count'] ?? 0;

        echo json_encode([
            'success' => true,
            'user' => [
                'id' => $current_user->id,
                'name' => $current_user->username,
                'picture' => $pic_large . "?t=" . time(),
                'picture_small' => $pic_small . "?t=" . time(),
                'alert' => $current_user->alert,
                'is_verified' => ($current_user->verify_token === null) ? true : false,
                'stats' => [
                    'followers' => $followers_count,
                    'following' => $following_count,
                    'creations' => $creations_count,
                ],
            ],
        ]);
        exit;
    }
}

function logout(?bool $redirect = false) {
    global $conn;

    if(session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }

    $token_raw = $_SESSION['tokenid'] ?? $_COOKIE['token'] ?? null;

    if ($token_raw !== null) {
        $token_hashed = hash('sha256', $token_raw);

        if (!$conn->connect_error) {
            $stmt = $conn->prepare("DELETE FROM sessions WHERE id = ? LIMIT 1");
            $stmt->bind_param("s", $token_hashed);
            $stmt->execute();
            $stmt->close();
        }
    } else {
        return false;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        unset($_SESSION['tokenid'], $_SESSION['userid']);
    }

    if (isset($_COOKIE['token'])) {
        unset($_COOKIE['token']);
    }

    if ($redirect === true) {
        header('Location: /index.php');
    }

    return true;
}

function regenerate_session() {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/what_browser.php';
    global $conn;

    if (!loggedin()) {
        return false;
    }

    $token_raw = $_SESSION['tokenid'] ?? $_COOKIE['token'] ?? null;
    if(!$token_raw) {
        return false;
    }

    $old_token = hash('sha256', $token_raw);
    $user_ip = $_SERVER['REMOTE_ADDR'];
    $raw_ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $user_agent = get_browser_name($raw_ua) . ", " . get_system_name($raw_ua);

    $stmt_check = $conn->prepare("SELECT remember, login_from, user_agent FROM sessions WHERE id = ?");
    $stmt_check->bind_param("s", $old_token);
    $stmt_check->execute();
    $res = $stmt_check->get_result();

    if ($res && $res->num_rows > 0) {
        $stored = $res->fetch_assoc();
        $stmt_check->close();

        if ($stored['user_agent'] !== $user_agent || !ip_subnet_same($stored['login_from'], $user_ip)) {            
            return logout(false);
        }

        if ((int)$stored['remember'] !== 1) {
            return true;
        }
    } else {
        $stmt_check->close();
        return false;
    }

    $new_raw = bin2hex(random_bytes(32)); 
    $new_token = hash('sha256', $new_raw);
    $active = time();

    $stmt_upd = $conn->prepare("UPDATE sessions SET id = ?, timestamp = ?, login_from = ?, user_agent = ? WHERE id = ? AND remember = 1");
    $stmt_upd->bind_param("sssss", $new_token, $active, $user_ip, $user_agent, $old_token);
    if ($stmt_upd->execute()) {
        $stmt_upd->close();
        session_regenerate_id(true);
        $_SESSION['tokenid'] = $new_raw;
        return true;
    } else {
        $stmt_upd->close();
        return false;
    }
}

function loggedin() {
    //If session is already set, they are logged in
    if (isset($_SESSION['userid']) && isset($_SESSION['tokenid'])) {
        return true;
    }

    //If session died but they have a browser cookie, they might be loggable-in
    if (isset($_COOKIE['token'])) {
        return true;
    }

    return false;
}
?>