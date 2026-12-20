<?php

namespace App\Services;

use App\Support\WebsiteContent;
use Illuminate\Support\Facades\Storage;

class BrandFavicon
{
    public function publicUrl(): ?string
    {
        $stored = trim((string) (WebsiteContent::all()['brand_favicon'] ?? ''));
        if ($stored === '') {
            return null;
        }

        return rtrim((string) config('app.url'), '/').'/api/v1/brand/favicon?v='.substr(sha1($stored), 0, 12);
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public function payload(): ?array
    {
        $path = $this->localPath();
        if (! $path || ! is_file($path)) {
            return null;
        }

        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        $png = $this->toSquarePng($raw);
        if ($png) {
            return ['bytes' => $png, 'mime' => 'image/png'];
        }

        $mime = mime_content_type($path) ?: 'image/x-icon';

        return ['bytes' => $raw, 'mime' => $mime];
    }

    public function convertStoredUpload(string $relativePath): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($relativePath)) {
            return null;
        }

        $raw = $disk->get($relativePath);
        $png = is_string($raw) ? $this->toSquarePng($raw) : null;
        if (! $png) {
            return null;
        }

        $pngPath = preg_replace('/\.[^.]+$/', '', $relativePath).'.png';
        $disk->put($pngPath, $png);
        if ($pngPath !== $relativePath) {
            $disk->delete($relativePath);
        }

        return $pngPath;
    }

    private function localPath(): ?string
    {
        $stored = trim((string) (WebsiteContent::all()['brand_favicon'] ?? ''));
        if ($stored === '') {
            return null;
        }

        $path = parse_url($stored, PHP_URL_PATH) ?: $stored;
        $path = '/'.ltrim(preg_replace('#/+#', '/', $path) ?? $path, '/');
        if (! str_starts_with($path, '/storage/')) {
            return null;
        }

        $relative = substr($path, strlen('/storage/'));
        $full = storage_path('app/public/'.$relative);

        return is_file($full) ? $full : null;
    }

    private function toSquarePng(string $raw): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $source = @imagecreatefromstring($raw);
        if (! $source) {
            return null;
        }

        $size = 192;
        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);
        imagealphablending($canvas, true);

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min($size / max($width, 1), $size / max($height, 1));
        $drawWidth = max(1, (int) round($width * $scale));
        $drawHeight = max(1, (int) round($height * $scale));
        $dx = (int) floor(($size - $drawWidth) / 2);
        $dy = (int) floor(($size - $drawHeight) / 2);
        imagecopyresampled($canvas, $source, $dx, $dy, 0, 0, $drawWidth, $drawHeight, $width, $height);

        ob_start();
        imagepng($canvas);
        $png = ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        return is_string($png) && $png !== '' ? $png : null;
    }
}
