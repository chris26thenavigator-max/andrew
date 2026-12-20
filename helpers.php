<?php

function crms_image_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return 'car-placeholder.svg';
    }

    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }

    $filename = basename(str_replace('\\', '/', $path));
    return is_file(__DIR__ . DIRECTORY_SEPARATOR . $filename) ? $filename : 'car-placeholder.svg';
}
