<?php
require_once "../../app/http/HttpContext.php";
require_once "../../app/util/Exceptions.php";
require_once "../../app/http/ServerException.php";

use app\http\HttpContext;
use app\http\HttpResponseCode;
use app\http\ServerException;
use app\util\Exceptions;

HttpContext::wrap(function () {
    // Check if file was uploaded
    Exceptions::requireExist($_FILES['file'], "file not found in body");
    Exceptions::requireTrue($_FILES['file']['error'] === UPLOAD_ERR_OK, "file upload error");
    $uploadedFile = $_FILES['file']['tmp_name'];
    $extractDir = __DIR__ . '/uploads_' . uniqid(); // temporary folder
    mkdir($extractDir);

    // Extract the zip
    $zip = new ZipArchive();
    if ($zip->open($uploadedFile) === TRUE) {
        $zip->extractTo($extractDir);
        $zip->close();
    } else {
        throw new ServerException(HttpResponseCode::BAD_REQUEST, "Failed to open ZIP file");
    }

    // Read all JSON files and decode
    $objects = [];
    foreach (glob("$extractDir/*.json") as $jsonFile) {
        $jsonData = file_get_contents($jsonFile);
        $decoded = json_decode($jsonData);
        if ($decoded !== null) {
            $objects[] = $decoded;
        }
    }

    // Clean up temp files
    array_map('unlink', glob("$extractDir/*.json"));
    rmdir($extractDir);

    // Return as JSON array
    return $objects;
}, 'POST');
