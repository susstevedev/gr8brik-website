<?php
/**
 * horrible name btw
 */
enum AnalTypes : string {
    case User = 'user';
    case Creation = 'creation';
    case Forum = 'forum';
}

class Cookie {
    public ?int $userId = null;

    public function __construct(User $user) {
        if(!loggedin() || !$user) {
            return false;
        }

        if(!isset($user->id)) {
            return false;
        }

        if(!self::allow_analytics()) {
            return false;
        }

        $this->userId = $user->id;
    }

    public static function controls() {
        if (isset($_COOKIE['cookieControlPrefs'])) {
            $saved_prefs = json_decode(stripslashes($_COOKIE['cookieControlPrefs']), true);
            if (is_array($saved_prefs)) {
                return $saved_prefs;
            } else {
                setcookie("cookieControlPrefs", "", time() - 3600, "/");
                unset($_COOKIE["cookieControlPrefs"]);
                return [];
            }
        } else {
            return [];
        }
    }

    public static function allow_analytics() {
        if(!loggedin()) {
            return false;
        }

        $cookie = Cookie::controls();

        if(in_array('analytics', $cookie)) {
            if (!isset($_SESSION['last_analytics'])) {
                $_SESSION['last_analytics'] = time();
                return true;
            }

            return true;
        } else {
            return false;
        }
    }

    /**
     * Creates a new analytics record in the analytics table
     * @param $type one of the enum AnalTypes
     */
    public function create_analytics(mixed $db, int $id, AnalTypes $type) {
        if(!loggedin()) {
            return false;
        }

        if(!Cookie::allow_analytics()) {
            return false;
        }

        if(!$this->userId) {
            return false;
        }
        $me = $this->userId;
        $db_type = $type->value;

        $stmt = $db->prepare("INSERT INTO analytics (my_user, their_user, type) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("iis", $me, $id, $db_type);
        $stmt->execute();
        return $db->insert_id ?? true;
    }

    public function analytics_user(mixed $db, int $id, ?string $content = 'No string hast been provided! Sorcery!') {
        if(!loggedin()) {
            return false;
        }

        if(!Cookie::allow_analytics()) {
            return false;
        }

        if(!$this->userId) {
            return false;
        }
        $me = $this->userId ?? 0;

        $stmt = $db->prepare("INSERT INTO analytics (my_user, their_user, content_string, type) VALUES (?, ?, ?, 'user')");
        $stmt->bind_param("iis", $me, $id, $content);
        $stmt->execute();
        return $db->insert_id ?? true;
    }

    public function analytics_creation(mixed $db, int $id, ?string $content = 'No string hast been provided! Sorcery!') {
        if(!loggedin()) {
            return false;
        }

        if(!Cookie::allow_analytics()) {
            return false;
        }

        if(!$this->userId) {
            return false;
        }
        $me = $this->userId ?? 0;

        $stmt = $db->prepare("INSERT INTO analytics (my_user, their_user, content_string, type) VALUES (?, ?, ?, 'creation')");
        $stmt->bind_param("iis", $me, $id, $content);
        $stmt->execute();
        return $db->insert_id ?? true;
    }

    public function analytics_forum(mixed $db, int $id, ?string $content = 'No string hast been provided! Sorcery!') {
        if(!loggedin()) {
            return false;
        }

        if(!Cookie::allow_analytics()) {
            return false;
        }

        if(!$this->userId) {
            return false;
        }
        $me = $this->userId ?? 0;

        $stmt = $db->prepare("INSERT INTO analytics (my_user, their_user, content_string, type) VALUES (?, ?, ?, 'forum')");
        $stmt->bind_param("iis", $me, $id, $content);
        $stmt->execute();
        return $db->insert_id ?? true;
    }

    public static function del_old_analytics(mixed $db, ?int $days = 30, ?int $lasttime = 43200) {
        if ($days <= 0) {
            return false;
        }

        if (isset($_SESSION['last_analytics_cleanup']) && (time() - $_SESSION['last_analytics_cleanup'] < $lasttime)) { //default is 12 hours
            return false;
        }

        $_SESSION['last_analytics_cleanup'] = time();

        $stmt = $db->prepare("DELETE FROM analytics WHERE time < NOW() - INTERVAL ? DAY");
        $stmt->bind_param("i", $days);

        return $stmt->execute();
    }
}
?>