<?php

$files = array_merge(
    glob(__DIR__ . '/*Test.php'),
    glob(__DIR__ . '/manager/*Test.php')
);
$failed = 0;
$passed = 0;

echo "Running " . count($files) . " test files...\n\n";

foreach ($files as $file) {
    $basename = basename($file);
    echo "Running $basename... ";

    $output = [];
    $returnVar = 0;
    exec("php \"$file\"", $output, $returnVar);

    if ($returnVar === 0) {
        echo "[PASS]\n";
        $passed++;
    } else {
        echo "[FAIL]\n";
        $failed++;
        echo "--------------------------------------------------\n";
        echo implode("\n", $output) . "\n";
        echo "--------------------------------------------------\n";
    }
}

echo "\nSummary: $passed Passed, $failed Failed.\n";

if ($failed > 0) {
    exit(1);
}
