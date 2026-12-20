<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BrandFavicon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Authenticated image uploads (weight photos, item images, brand assets).
 * Validates mime/size; stores under storage/app/public/uploads.
 */
class MediaController extends Controller
{
    public function upload(Request $request)
    {
        $data = $request->validate([
            'file' => [
                'required',
                'file',
                'max:5120', // 5 MB
                'mimes:jpg,jpeg,png,webp,ico',
            ],
            'purpose' => 'nullable|in:weight_photo,item_image,service_icon,brand_logo_light,brand_logo_dark,brand_favicon,other',
        ]);

        $file = $data['file'];
        $purpose = $data['purpose'] ?? 'other';
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');

        if ($purpose === 'brand_favicon' && ! in_array($ext, ['png', 'ico', 'webp', 'jpg', 'jpeg'], true)) {
            $ext = 'png';
        }

        $name = $purpose . '/' . now()->format('Y/m') . '/' . Str::uuid() . '.' . $ext;
        $path = $file->storeAs('uploads', $name, 'public');
        if ($purpose === 'brand_favicon') {
            $converted = app(BrandFavicon::class)->convertStoredUpload($path);
            if ($converted) {
                $path = $converted;
            }
        }
        $relative = Storage::disk('public')->url($path);
        $absolute = str_starts_with($relative, 'http')
            ? $relative
            : rtrim((string) config('app.url'), '/') . '/' . ltrim($relative, '/');

        return response()->json([
            'url' => $absolute,
            'path' => $path,
            'purpose' => $purpose,
            'size' => Storage::disk('public')->size($path),
            'mime' => Storage::disk('public')->mimeType($path) ?: $file->getMimeType(),
        ], 201);
    }
}
