<?php
// Script to create missing image directories
echo "Creating missing image directories...<br>";

$directories = [
    __DIR__ . '/images/uploads',
    __DIR__ . '/images/categories',
    __DIR__ . '/assets/images'
];

foreach ($directories as $dir) {
    if (!file_exists($dir)) {
        if (mkdir($dir, 0755, true)) {
            echo "✓ Created directory: $dir<br>";
        } else {
            echo "✗ Failed to create directory: $dir<br>";
        }
    } else {
        echo "✓ Directory already exists: $dir<br>";
    }
}

echo "<br>Directory creation complete!<br>";
echo "You can now test your image display system.<br>";
?> 