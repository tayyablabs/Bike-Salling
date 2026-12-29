<?php

declare(strict_types=1);

/**
 * Validate and store an uploaded bike image under public/bikes/uploads.
 *
 * @param array<string, mixed> $file Entry from $_FILES.
 *
 * @return string|null Public relative path, or null when no file was sent.
 */
function store_uploaded_image(array $file): ?string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The image upload failed. Please try again.');
    }

    $maxBytes = (int) config('uploads.max_bytes', 5 * 1024 * 1024);
    $size = (int) ($file['size'] ?? 0);

    if ($size <= 0 || $size > $maxBytes) {
        throw new RuntimeException('The image must be 5 MB or smaller.');
    }

    $temporaryPath = (string) ($file['tmp_name'] ?? '');
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
        throw new RuntimeException('The uploaded file could not be verified.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($temporaryPath) ?: '';

    $extensions = config('uploads.mime_extensions', []);
    if (!is_array($extensions) || !isset($extensions[$mimeType])) {
        throw new RuntimeException('Upload a JPG, PNG, or WebP image.');
    }

    $dimensions = @getimagesize($temporaryPath);
    if ($dimensions === false || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
        throw new RuntimeException('The uploaded file is not a valid image.');
    }

    $maxDimension = (int) config('uploads.max_dimension', 6000);
    if ($dimensions[0] > $maxDimension || $dimensions[1] > $maxDimension) {
        throw new RuntimeException('The image dimensions are too large.');
    }

    $directory = (string) config('uploads.directory', BASE_PATH . '/uploads');
    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('The upload directory is not available.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
    $destination = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($temporaryPath, $destination)) {
        throw new RuntimeException('The image could not be saved. Please try again.');
    }

    @chmod($destination, 0644);

    return (string) config('uploads.public_prefix', 'uploads/') . $filename;
}

/**
 * Validate and store a bounded multi-file bike photo upload.
 *
 * @param array<string, mixed> $files PHP's normalized multi-file upload entry.
 * @return list<string> Public relative paths in upload order.
 */
function store_uploaded_images(array $files, int $maximum): array
{
    $names = $files['name'] ?? [];
    if (!is_array($names) || $names === []) {
        return [];
    }

    foreach (['type', 'tmp_name', 'error', 'size'] as $field) {
        if (!is_array($files[$field] ?? null) || count($files[$field]) !== count($names)) {
            throw new RuntimeException('The selected photos could not be read. Please try again.');
        }
    }

    $selectedIndexes = array_values(array_filter(
        array_keys($names),
        static fn (int|string $index): bool => (int) ($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
    ));
    if ($selectedIndexes === []) {
        return [];
    }

    if ($maximum < 1 || count($selectedIndexes) > $maximum) {
        throw new RuntimeException('Choose no more than ' . max(0, $maximum) . ' photos.');
    }

    $stored = [];

    try {
        foreach ($selectedIndexes as $index) {
            $file = [];
            foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $field) {
                $file[$field] = $files[$field][$index] ?? null;
            }

            $path = store_uploaded_image($file);
            if ($path !== null) {
                $stored[] = $path;
            }
        }
    } catch (Throwable $exception) {
        foreach ($stored as $path) {
            $absolutePath = PUBLIC_PATH . '/' . $path;
            if (is_file($absolutePath)) {
                @unlink($absolutePath);
            }
        }

        throw $exception;
    }

    return $stored;
}
