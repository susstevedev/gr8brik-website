<?php
ob_start();

// TEMPORARY
header("Access-Control-Allow-Origin: http://localhost");
header('Access-Control-Allow-Credentials: true');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    exit(0);
}

//dev only
error_reporting(E_ALL);
ini_set('display_errors', '1');

// constants
require_once 'constants.php';
require_once 'mysql.php';
require_once 'errors.php';
require_once 'ipban.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/utils/what_browser.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/cookie.php';

class SessHandler implements SessionHandlerInterface {
    private ?mysqli $db = null;
    private mixed $userId = null;
    private bool|null $active = true;

    public function __construct(mysqli $db) {
        $this->db = $db;
    }

    public function user(mixed $user): void {
        $this->userId = $user ?? null;
    }

    public function open($save_path, $session_name):bool {
		if (!$this->db || $this->db->connect_error) {
            return false;
        }
        return true;
    }

    public function close():bool {
        if ($this->db) {
            return true;
        }
        return false;
    }

    public function read($id):string {
        try {
            $id = hash('sha256', $id);
            $stmt = $this->db->query("SELECT data, active FROM php_sessions WHERE id = '$id'");
            $row = $stmt->fetch_assoc();

            if(!$stmt) {
                throw new SessHandlerException;
            }
        } catch (\SessHandlerException $th) {
            ErrorRegistry::ErrorPage(ErrorRegistry::get('db', 'query_fail'), $th->getMessage());
            exit;
        }

        if($row) {
            try {
                $this->active = (bool)$row['active'];
                if($row['data'] && $this->active) {
                    return $row['data'];
                } else if($row['data'] && !$this->active) {
                    throw new SessHandlerException(ErrorRegistry::get('auth', 'bad_auth'));
                }
            } catch (\SessHandlerException $th) {
                ErrorRegistry::ErrorPage('Session Exception', $th->getMessage());
                exit;
            }
        }

        return '';
    }

    public function write($id, $data): bool {
        $is_active = $this->active;
        $userid = $this->userId;

        try {
            if($is_active) {
                $id = hash('sha256', $id);
                $ip = $_SERVER['REMOTE_ADDR'];
                $useragent = UA; //UA is defined in what_browser.php
                $timestamp = time();

                try {
                    $stmt = $this->db->query("
                        REPLACE INTO php_sessions (id, data, timestamp, ip, ua, userid, active)
                        VALUES ('$id', '$data', '$timestamp', '$ip', '$useragent', '$userid', '$is_active')
                    ");
                    return $stmt;
                } catch (\SessHandlerException $th) {
                    ErrorRegistry::ErrorPage(ErrorRegistry::get('db', 'query_fail'), $th->getMessage());
                    exit;
                }
            } else {
                throw new SessHandlerException(ErrorRegistry::get('auth', 'bad_auth'));
            }
        } catch (\SessHandlerException $th) {
            ErrorRegistry::ErrorPage('Session Exception', $th->getMessage());
            exit;
        }
    }

    public function destroy($id):bool {
        $id = hash('sha256', $id);
        $stmt = $this->db->query("DELETE FROM php_sessions WHERE id = '$id' AND active = 1");
        return $stmt;
    }

    public function gc($maxlifetime):int {
        $old = time() - $maxlifetime;
        $stmt = $this->db->query("DELETE FROM php_sessions WHERE timestamp < '$old' AND active = 1");
        $rows = $stmt ? $this->db->affected_rows : false;
        return $rows;
    }
}

$handler = new SessHandler(Database::get(DB_NAME, false, true));
session_set_save_handler($handler, true);

ini_set('session.gc_maxlifetime', 172800);
ini_set('session.cookie_lifetime', 172800);
ini_set('session.gc_probability', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['userid'])) {
    $handler->user($_SESSION['userid']);
}

if(APP_CONFIG['APP_FEATURES']['RATE_LIMITING_ENABLE']) {
    if (!isset($_SESSION['requests'])) {
        $_SESSION['requests'] = [];
    }

    $_SESSION['requests'] = array_filter($_SESSION['requests'] ?? [], function ($timestamp) {
        return $timestamp > time() - 100;
    });

    $_SESSION['requests'][] = time();
    $requests = count($_SESSION['requests']);

    if ($requests >= 60) {
        if ($requests >= 100) {
            $db = Database::get(DB_NAME);

            $ipbano = new IpBans($db);
            $ban = $ipbano->getBan();
            if($ban) {
                $ipbano->displayBan($ban);
            } else {
                $ip = $_SERVER['REMOTE_ADDR'];
                $date = date("Y-m-d H:i:s");
                $until = date('Y-m-d H:i:s', strtotime('+1 hour'));
                $reason = "IP banned for one hour due to spam.";

                $block = $db->prepare("INSERT INTO ip_bans (ip, ban_at, ban_until, reason) VALUES (?, ?, ?, ?)");
                $block->bind_param("ssss", $ip, $date, $until, $reason);
                $block->execute();
                $block->close();
                $db->close();
            }
        }

        $oldest = min($_SESSION['requests']);
        $remaining = max(1, 100 - (time() - $oldest)); 
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $json = (stripos($contentType, 'application/json') !== false) || (stripos($accept, 'application/json') !== false);

        http_response_code(429);
        header("Retry-After: " . $remaining);
        $message = 'You are sending too many requests. Please wait ' . $remaining . ' seconds.';

        if (!$json) {
            echo $message;
        } else {
            header('Content-Type: application/json');
            echo json_encode(['error' => $message, 'message' => $message, 'success' => false, 'code' => '429']);
        }
        exit;
    }
}

if (!isset($_SESSION['_csrf']) || $_SESSION['_csrf']['updated'] - time() >= 60) {
    $token = bin2hex(random_bytes(16));
    $_SESSION['csrf'] = $token;
    $_SESSION['_csrf'] = [
        'token' => $token,
        'updated' => time(),
    ];
    unset($token);
}

define('csrf', $_SESSION['csrf']);

/**
 * Checks if a given string is the set CSRF token
 * @param string $string user input
 */
function valid_csrf(string $string):bool {
    if(isset($_SESSION['_csrf'])) {
        if(isset($_SESSION['_csrf']['token'])) {
            if(hash_equals($_SESSION['_csrf']['token'], $string)) {
                return true;
            }
        }
    }

    return false;
}

$db = Database::get(DB_NAME);
$ipbano = new IpBans($db);
$ban = $ipbano->getBan();
if($ban) {
    $ipbano->displayBan($ban);
}

if(!in_array('site-prefs', Cookie::controls())) {
    if(isset($_COOKIE['mode'])) {
        setcookie("mode", "", time() - 3600, "/");
        unset($_COOKIE["mode"]);
    }
}

if (isset($_GET['get_csrf_token'])) {
    echo json_encode(['new' => $_SESSION['_csrf'], 'csrf_token' => $_SESSION['csrf']]);
    exit;
}
?>