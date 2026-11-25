<?php

declare(strict_types=1);

final class DoctorMediaValidation
{
    private const EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'],
        'image/webp' => ['webp'], 'application/pdf' => ['pdf'],
    ];

    public function __construct(private ?string $pdfValidator, private ?string $scanner) {}

    public function file(#[SensitiveParameter] string $path, #[SensitiveParameter] string $name, bool $picture): array
    {
        if (!preg_match('/\A[^\p{C}\/\\\\:]+\z/u', $name) || trim($name) !== $name) {
            throw new InvalidArgumentException('Invalid media filename.');
        }
        $limit = $picture ? 5242880 : 10485760;
        // Paths are provided by the private worker ingress, never by a browser field.
        $source = @fopen($path, 'rb');
        if ($source === false) {
            throw new InvalidArgumentException('The media file is unavailable.');
        }
        try {
            $bytes = stream_get_contents($source, $limit + 1);
        } finally {
            fclose($source);
        }
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > $limit) {
            throw new InvalidArgumentException('The media file is empty or exceeds its size limit.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::EXTENSIONS[$mime]) || !in_array($extension, self::EXTENSIONS[$mime], true)
            || ($picture ? $mime === 'application/pdf' : $mime === 'image/webp')) {
            throw new InvalidArgumentException('The file extension or content type is unsupported.');
        }
        if ($mime === 'application/pdf') {
            if (!str_starts_with($bytes, '%PDF-')) {
                throw new InvalidArgumentException('The PDF signature is invalid.');
            }
            $this->inspect($bytes, $this->pdfValidator, ['--check'], 'PDF structural validation');
        } else {
            $bytes = $this->decodeImage($bytes, $mime, $picture);
        }
        if (!$picture) {
            $this->inspect($bytes, $this->scanner, ['--no-summary', '--fdpass'], 'malware scanning');
        }
        if ($bytes === '' || strlen($bytes) > $limit) {
            throw new InvalidArgumentException('The processed media file exceeds its size limit.');
        }
        return ['content' => $bytes, 'mime' => $mime, 'bytes' => strlen($bytes), 'digest' => hash('sha256', $bytes)];
    }

    private function decodeImage(#[SensitiveParameter] string $bytes, string $mime, bool $picture): string
    {
        if (!extension_loaded('gd')) {
            throw new RuntimeException('The image decoder is unavailable.');
        }
        $info = @getimagesizefromstring($bytes);
        // Bound decoded memory independently of the compressed upload byte limit.
        if ($info === false || $info['mime'] !== $mime) {
            throw new InvalidArgumentException('The image is invalid.');
        }
        if ($info[0] * $info[1] > 16000000) {
            throw new InvalidArgumentException('The image exceeds the decoder resource budget.');
        }
        $warning = false;
        set_error_handler(static function () use (&$warning): bool {
            $warning = true;
            return true;
        });
        try {
            $image = imagecreatefromstring($bytes);
        } finally {
            restore_error_handler();
        }
        if ($image === false || $warning) {
            throw new InvalidArgumentException('The image could not be decoded completely.');
        }
        if (!$picture) {
            return $bytes;
        }
        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('Media validation storage is unavailable.');
        }
        try {
            if ($mime !== 'image/jpeg') {
                imagesavealpha($image, true);
            }
            $ok = match ($mime) {
                'image/jpeg' => @imagejpeg($image, $stream),
                'image/png' => @imagepng($image, $stream),
                'image/webp' => function_exists('imagewebp') && @imagewebp($image, $stream),
            };
            rewind($stream);
            $encoded = $ok ? stream_get_contents($stream, 5242881) : false;
            if (!is_string($encoded) || $encoded === '') {
                throw new RuntimeException('The profile image could not be encoded.');
            }
            return $encoded;
        } finally {
            fclose($stream);
        }
    }

    private function inspect(#[SensitiveParameter] string $bytes, ?string $tool, array $arguments, string $label): void
    {
        if ($tool === null || !is_file($tool) || realpath($tool) !== $tool) {
            throw new RuntimeException($label . ' is unavailable.');
        }
        $copy = tmpfile();
        if ($copy === false) {
            throw new RuntimeException('Media validation storage is unavailable.');
        }
        try {
            if (fwrite($copy, $bytes) !== strlen($bytes) || !fflush($copy)) {
                throw new RuntimeException('Media validation storage is unavailable.');
            }
            $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            $process = @proc_open(
                [$tool, ...$arguments, stream_get_meta_data($copy)['uri']],
                [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
                $pipes,
                null,
                [],
                ['bypass_shell' => true]
            );
            if (!is_resource($process)) {
                throw new RuntimeException($label . ' could not start.');
            }
            $deadline = hrtime(true) + 15000000000;
            try {
                do {
                    $status = proc_get_status($process);
                    if (!$status['running']) {
                        if ($status['exitcode'] !== 0) {
                            throw new InvalidArgumentException($label . ' did not accept the file.');
                        }
                        return;
                    }
                    usleep(50000);
                } while (hrtime(true) < $deadline);
                throw new RuntimeException($label . ' timed out.');
            } finally {
                if ($status['running']) {
                    proc_terminate($process, 9);
                }
                proc_close($process);
            }
        } finally {
            fclose($copy);
        }
    }
}
