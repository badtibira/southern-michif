<?php
declare(strict_types=1);

// Stores and sends recordings, pictures and documents.

const MEDIA = [
    'audio/mpeg' => 'audio/mpeg', 'audio/mp3' => 'audio/mpeg', 'audio/x-m4a' => 'audio/mp4', 'audio/mp4' => 'audio/mp4', 'audio/x-wav' => 'audio/wav', 'audio/wav' => 'audio/wav',
    'audio/ogg' => 'audio/ogg', 'application/ogg' => 'audio/ogg', 'audio/flac' => 'audio/flac', 'audio/x-flac' => 'audio/flac', 'audio/webm' => 'audio/webm',
    'video/mp4' => 'video/mp4', 'video/webm' => 'video/webm', 'video/quicktime' => 'video/quicktime',
    'image/jpeg' => 'image/jpeg', 'image/png' => 'image/png', 'image/webp' => 'image/webp', 'application/pdf' => 'application/pdf', 'text/plain' => 'text/plain',
];

function mediaPath(string $name = ''): string
{
    $dir = config('media_folder') ?: __DIR__ . '/media';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
        file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir . '/' . $name;
}

function nationBytes(int $nationId): int
{
    return (int)value('SELECT COALESCE(SUM(f.bytes), 0) FROM culture_files f JOIN culture_items i ON i.id = f.item_id WHERE i.nation_id = ?', [$nationId]);
}

/** Phones write the place a photo was taken inside the file. Saving the picture again drops that. */
function cleanPicture(string $path, string $mime): bool
{
    [$w, $h] = getimagesize($path) ?: [0, 0];
    if (!$w || $w * $h > 40000000) {
        return false;
    }
    $img = match ($mime) { 'image/jpeg' => imagecreatefromjpeg($path), 'image/png' => imagecreatefrompng($path), default => imagecreatefromwebp($path) };
    if (!$img) {
        return false;
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $turn = [3 => 180, 6 => 270, 8 => 90][(@exif_read_data($path)['Orientation'] ?? 1)] ?? 0;
        $img = $turn ? imagerotate($img, $turn, 0) : $img;
    }
    imagealphablending($img, false);
    imagesavealpha($img, true);
    return match ($mime) { 'image/jpeg' => imagejpeg($img, $path, 92), 'image/png' => imagepng($img, $path), default => imagewebp($img, $path, 92) };
}

/** Phone videos and voice memos can hold coordinates such as "+48.8577-100.0650/". Blanks the digits in place. */
function cleanCoordinates(string $path): void
{
    $f = fopen($path, 'r+b');
    $overlap = 64;
    for ($at = 0; ; $at += 1048576) {
        fseek($f, $at);
        $block = fread($f, 1048576 + $overlap);
        if ($block === '' || $block === false) {
            break;
        }
        if (preg_match_all('~[+-]\d{2}\.\d{2,8}[+-]\d{3}\.\d{2,8}([+-]\d{1,6}(\.\d{1,6})?)?/~', $block, $found, PREG_OFFSET_CAPTURE)) {
            foreach ($found[0] as [$text, $offset]) {
                fseek($f, $at + $offset);
                fwrite($f, preg_replace('/\d/', '0', $text));
            }
        }
        if (strlen($block) < 1048576 + $overlap) {
            break;
        }
    }
    fclose($f);
}

function dropFiles(int $itemId, int $fileId = 0): void
{
    foreach (rows('SELECT id, stored_name FROM culture_files WHERE item_id = ?' . ($fileId ? ' AND id = ' . $fileId : ''), [$itemId]) as $f) {
        run('DELETE FROM culture_files WHERE id = ?', [$f['id']]);
        @unlink(mediaPath($f['stored_name']));
    }
}

/** Sends a file, in parts when the browser asks, so long recordings can be skipped through. */
function sendFile(array $f): never
{
    session_write_close();
    @set_time_limit(0);
    $path = mediaPath($f['stored_name']);
    if (!is_file($path)) {
        stop('That file is missing.', 404);
    }
    $size = filesize($path);
    $from = 0;
    $to = $size - 1;
    if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m) && ($m[1] !== '' || $m[2] !== '')) {
        $from = $m[1] === '' ? max(0, $size - (int)$m[2]) : (int)$m[1];
        $to = $m[1] === '' || $m[2] === '' ? $to : min((int)$m[2], $to);
        if ($from > $to) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $from-$to/$size");
    }
    $inline = preg_match('~^(audio|video|image)/~', $f['mime']) ? 'inline' : 'attachment';
    header('Content-Type: ' . $f['mime']);
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($to - $from + 1));
    header('Content-Disposition: ' . $inline . "; filename*=UTF-8''" . rawurlencode($f['name']));
    while (ob_get_level()) {
        ob_end_clean();
    }
    $h = fopen($path, 'rb');
    fseek($h, $from);
    for ($left = $to - $from + 1; $left > 0 && !feof($h) && !connection_aborted(); $left -= strlen($part)) {
        $part = fread($h, min(262144, $left));
        echo $part;
        flush();
    }
    exit;
}
