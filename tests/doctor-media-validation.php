<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/doctor-media-validation.php';

if (!extension_loaded('gd') || !function_exists('imagewebp')) {
    throw new RuntimeException('Run this test with JPEG, PNG and WebP enabled in PHP GD.');
}

function reject(DoctorMediaValidation $validator, string $file, string $name, bool $picture, string $reason): void
{
    try {
        $validator->file($file, $name, $picture);
    } catch (InvalidArgumentException | RuntimeException $error) {
        if (str_contains($error->getMessage(), $reason)) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException('Expected media validation failure.');
}

$file = tempnam(sys_get_temp_dir(), 'doctor-media-validation-');
if ($file === false) {
    throw new RuntimeException('Could not create temporary file.');
}
$validation = new DoctorMediaValidation(null, null);
$image = imagecreatetruecolor(12, 12);
try {
    foreach (['jpeg' => 'imagejpeg', 'png' => 'imagepng', 'webp' => 'imagewebp'] as $ext => $encode) {
        if (!$encode($image, $file)) {
            throw new RuntimeException('Could not encode the test image.');
        }
        $result = $validation->file($file, 'selected.' . $ext, true);
        if ($result['mime'] !== 'image/' . $ext || $result['bytes'] !== strlen($result['content'])
            || $result['digest'] !== hash('sha256', $result['content'])) {
            throw new RuntimeException('Incorrect validated picture metadata.');
        }
    }
    reject($validation, $file, 'selected.webp', false, 'unsupported');
    imagepng($image, $file);
    reject($validation, $file, 'selected.jpg', true, 'unsupported');
    reject($validation, $file, '../selected.png', true, 'filename');
    reject($validation, $file, '..\\selected.png', true, 'filename');
    reject($validation, $file, 'selected.png', false, 'malware scanning is unavailable');
    $content = file_get_contents($file);
    $boundary = imagecreatetruecolor(4000, 4000);
    imagepng($boundary, $file);
    unset($boundary);
    $atBudget = file_get_contents($file);
    $validation->file($file, 'boundary.png', true);
    $header = substr_replace(substr($atBudget, 12, 17), pack('N', 4001), 4, 4);
    $oversizedDimensions = substr($atBudget, 0, 12) . $header . pack('N', crc32($header)) . substr($atBudget, 33);
    file_put_contents($file, $oversizedDimensions);
    $dimensions = getimagesize($file);
    if ($dimensions[0] !== 4001 || $dimensions[1] !== 4000) {
        throw new RuntimeException('Invalid oversized-dimension fixture.');
    }
    reject($validation, $file, 'over-budget.png', true, 'exceeds the decoder resource budget');
    file_put_contents($file, substr($content, 0, 33));
    reject($validation, $file, 'selected.png', true, 'decoded');
    file_put_contents($file, '');
    reject($validation, $file, 'selected.png', true, 'empty');
    file_put_contents($file, str_repeat('x', 5242881));
    reject($validation, $file, 'selected.png', true, 'size limit');
    file_put_contents($file, str_repeat('x', 10485761));
    reject($validation, $file, 'selected.pdf', false, 'size limit');
    file_put_contents($file, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
    reject($validation, $file, 'selected.pdf', false, 'PDF structural validation is unavailable');
    echo "PASS JPEG, PNG, WebP, content mismatch, unsafe names, truncated/empty/oversized files, 16 MP boundary and fail-closed evidence validation.\n";
} finally {
    unlink($file);
}
