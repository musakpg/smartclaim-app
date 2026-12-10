<?php

namespace App\Services;

use App\Models\ClaimAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PrivateAttachmentStorage
{
    public function storeUploadedFile(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, 'private');
        $contents = Storage::disk('private')->get($path);

        try {
            $this->persist($path, $contents, $file->getMimeType() ?: 'application/octet-stream', $file->getClientOriginalName());
        } catch (Throwable $exception) {
            Log::warning('Attachment persistence to database failed; private disk fallback remains available.', [
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);
        }

        return $path;
    }

    public function persist(string $path, string $contents, string $mimeType, ?string $originalName = null): void
    {
        $path = $this->normalizePath($path);

        ClaimAttachment::updateOrCreate(
            ['path' => $path],
            [
                'mime_type' => $mimeType ?: 'application/octet-stream',
                'original_name' => $originalName ? mb_substr(basename($originalName), 0, 255) : null,
                'file_size' => strlen($contents),
                'content_base64' => base64_encode($contents),
            ]
        );
    }

    public function storeBytes(string $path, string $contents, string $mimeType, ?string $originalName = null): void
    {
        $path = $this->normalizePath($path);
        Storage::disk('private')->put($path, $contents);
        $this->persist($path, $contents, $mimeType, $originalName);
    }

    public function retrieve(string $path): ?array
    {
        $path = $this->normalizePath($path);

        try {
            $attachment = ClaimAttachment::where('path', $path)->first();
            if ($attachment) {
                $contents = base64_decode($attachment->content_base64, true);
                if ($contents === false) {
                    throw new \UnexpectedValueException('Stored attachment payload is invalid Base64.');
                }

                return [
                    'contents' => $contents,
                    'mime_type' => $attachment->mime_type,
                    'original_name' => $attachment->original_name,
                ];
            }
        } catch (Throwable $exception) {
            Log::notice('Persistent attachment lookup failed; checking private disk fallback.', [
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);
        }

        if (!Storage::disk('private')->exists($path)) {
            return null;
        }

        $contents = Storage::disk('private')->get($path);
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream';

        return [
            'contents' => $contents,
            'mime_type' => $mimeType,
            'original_name' => basename($path),
        ];
    }

    private function normalizePath(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            throw new \InvalidArgumentException('Invalid attachment path.');
        }

        return $path;
    }
}
