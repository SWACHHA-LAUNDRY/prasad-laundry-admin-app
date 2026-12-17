<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Authenticated image uploads (weight scale photos, item images).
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
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
            ],
            'purpose' => 'nullable|in:weight_photo,item_image,service_icon,other',
        ]);

        $file = $data['file'];
        $purpose = $data['purpose'] ?? 'other';
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $name = $purpose . '/' . now()->format('Y/m') . '/' . Str::uuid() . '.' . $ext;

        $path = $file->storeAs('uploads', $name, 'public');

        return response()->json([
            'url' => Storage::disk('public')->url($path),
            'path' => $path,
            'purpose' => $purpose,
            'size' => $file->getSize(),
            'mime' => $file->getMimeType(),
        ], 201);
    }
}
