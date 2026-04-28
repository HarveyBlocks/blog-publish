<?php

// Step 1: Create 3 objects
$object1 = (object)[
    "name" => "John",
    "age" => 30,
    "email" => "john.doe@example.com"
];

$object2 = (object)[
    "name" => "Jane",
    "age" => 25,
    "email" => "jane.smith@example.com"
];

$object3 = (object)[
    "name" => "Alice",
    "age" => 28,
    "email" => "alice.williams@example.com"
];

// Step 2: Convert objects to JSON format
$json1 = json_encode($object1);
$json2 = json_encode($object2);
$json3 = json_encode($object3);

// Step 3: Save the JSON objects to files
file_put_contents('object1.json', $json1);
file_put_contents('object2.json', $json2);
file_put_contents('object3.json', $json3);

// Step 4: Create a zip archive with the JSON files
$zip = new ZipArchive();
$zipFilename = 'objects.zip';

if ($zip->open($zipFilename, ZipArchive::CREATE) === TRUE) {
    $zip->addFile('object1.json');
    $zip->addFile('object2.json');
    $zip->addFile('object3.json');
    $zip->close();
}

// Step 5: Send the zip file to the frontend for download
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipFilename . '"');
header('Content-Length: ' . filesize($zipFilename));
readfile($zipFilename);

// Clean up by deleting the temporary files after download
unlink('object1.json');
unlink('object2.json');
unlink('object3.json');
unlink($zipFilename);
