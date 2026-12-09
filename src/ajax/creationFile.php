<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/mysql.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/errors.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/user.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/creation.php';

$crefile = new CreationFile();

if((isset($_GET['queryFile']) && isset($_GET['id'])) || (isset($_POST['queryFile']) && isset($_POST['id']))) {
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Content-Type: application/json');

    $creId = $_GET['id'] ?? $_POST['id'];
    $realAuth = $_SESSION['viewer'][$creId]['auth'] ?? null;
    $authToken = $_GET['auth'] ?? ($_POST['auth'] ?? null);

    $res = $crefile->queryFile($creId, $authToken, $realAuth);

    if($res['success'] === true) {
        view_creation($creId);
    }

    echo json_encode($res);
    exit;
}

if(isset($_GET['auth']) && isset($_GET['creId'])) {
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Content-Type: application/json');

    $creId = $_GET['creId'];
    $res = $crefile->auth($creId);

    $_SESSION['viewer'][$res->creId]['auth'] = $res->authToken;
    $_SESSION['viewer'][$res->creId]['creId'] = $res->creId;

    echo json_encode([
        'auth' => $res->authToken,
        'creId' => $res->creId,
        'url' => $res->URL,
    ]);
    exit;
}

if(isset($_GET['image']) && isset($_GET['creId'])) {
    $id = $_GET['creId'];

    $res = creation_image($id);
    $image_default = $_SERVER['DOCUMENT_ROOT'] . '/img/notavaliable.png';

    if($res) {
        $success = $res->success ?? false;
        $http = $res->http ?? 200;
        $mime = $res->mime ?? 'image/png';
        $path = $res->path ?? $image_default;

        if($success === true) {
            header("Content-Type: " . $mime);
            http_response_code($http);
            echo file_get_contents($path);
            exit;
        } else {
            header('Content-Type: image/png');
            http_response_code($http);
            echo file_get_contents($image_default);
            exit;
        }
    } else {
        header('Content-Type: image/png');
        http_response_code(500);
        echo file_get_contents($image_default);
        exit;
    }
}

if(isset($_GET['get_viewer_auth'])) {
    $oldid = isset($_GET['id']) ? $_GET['id'] : null;
    $id = isset($_GET['creId']) ? $_GET['creId'] : $oldid;

    http_response_code(400);
    echo json_encode([
        '__Viewer' => [
            '__Errors' => [
                0 => http_response_code(),
                1 => 'Use New Api',
            ],
        ],
        '__Modeler' => [
            '__Errors' => [
                0 => http_response_code(),
                1 => 'Use New Api'
            ],
        ],
    ]);
    exit;
}
?>