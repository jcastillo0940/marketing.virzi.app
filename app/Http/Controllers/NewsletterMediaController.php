<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class NewsletterMediaController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif', 'max:5120', 'dimensions:max_width=3000,max_height=3000'],
        ]);
        $file = $input['image'];
        $mime = $file->getMimeType();
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true), 422, 'Formato de imagen no permitido.');
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => 'gif',
        };
        $id = (string) Str::uuid();
        $path = "newsletter-media/{$id}.{$extension}";
        $disk = (string) config('filesystems.newsletter_media_disk', 'local');
        $contents = file_get_contents($file->getRealPath());
        abort_if($contents === false, 422, 'No se pudo leer la imagen.');

        if (! Storage::disk($disk)->put($path, $contents, ['visibility' => 'public', 'ContentType' => $mime])) {
            abort(500, 'No se pudo guardar la imagen.');
        }

        try {
            DB::table('newsletter_media')->insert([
                'id' => $id,
                'uploaded_by' => $request->user()->getAuthIdentifier(),
                'storage_path' => $path,
                'mime_type' => $mime,
                'byte_size' => strlen($contents),
                'sha256' => hash('sha256', $contents),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }

        return response()->json(['id' => $id, 'url' => route('newsletter-media.show', $id)], 201);
    }

    public function show(string $id): BinaryFileResponse|RedirectResponse
    {
        abort_unless(preg_match('/\A[0-9a-f-]{36}\z/i', $id) === 1, 404);
        $asset = DB::table('newsletter_media')->where('id', $id)->first(['storage_path', 'mime_type']);
        if ($asset === null || ! in_array($asset->mime_type, ['image/jpeg', 'image/png', 'image/gif'], true)) {
            throw new NotFoundHttpException;
        }
        $disk = (string) config('filesystems.newsletter_media_disk', 'local');
        if ($disk !== 'local') {
            return redirect()->away(Storage::disk($disk)->url($asset->storage_path));
        }
        $path = Storage::disk($disk)->path($asset->storage_path);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => $asset->mime_type,
            'Content-Disposition' => 'inline; filename="newsletter-image"',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
