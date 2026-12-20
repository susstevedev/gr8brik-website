<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/const/imgbb.php';

$cooldb = Database::get(DB_NAME);
$ImgBBO = new ImgBB($cooldb, IMGBB_API_KEY);

if(isset($_POST['upload']) && isset($_FILES['imagefile'])) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "use POST please"]);
        exit;
    }

    $image = $_FILES['imagefile'];

    $res = $ImgBBO->upload($image);
    echo json_encode($res);
    exit;
}

header('Content-Type: application/json');
$raw_input = file_get_contents('php://input');
$data = json_decode($raw_input, true);

if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "invalid json"]);
    exit;
}

if(isset($data['image'])) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "use POST please"]);
        exit;
    }

    $id = $data['id'];
    $res = $ImgBBO->get($id);
    echo json_encode($res);
    exit;
}
?>