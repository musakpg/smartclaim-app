<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Models\Vehicle;
use App\Services\PrivateAttachmentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FileAccessController extends Controller
{
    /**
     * Authorize and serve private files securely.
     *
     * @param string $folder
     * @param string $filename
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function serveFile($folder, $filename)
    {
        // Enforce authentication
        if (!Auth::check()) {
            abort(403, 'Unauthorized access.');
        }

        // Prevent directory traversal attacks
        if (str_contains($folder, '..') || str_contains($filename, '..') || str_contains($folder, '\\') || str_contains($filename, '\\')) {
            abort(403, 'Invalid file path traversal attempt.');
        }

        $cleanFolder = trim($folder, '/');
        $cleanFilename = trim($filename, '/');
        $path = $cleanFolder . '/' . $cleanFilename;

        $currentUser = Auth::user();
        $currentUserId = $currentUser->user_id ?? $currentUser->id;
        $normalizedRole = strtolower(trim($currentUser->role ?? ''));
        $isPrivileged = in_array($normalizedRole, ['manager', 'finance', 'fin'], true);

        $claimPathQuery = Claim::where(function ($query) use ($path) {
            $query->where('receipt_image_path', $path)->orWhere('payment_proof_path', $path);
        });
        $vehiclePathQuery = Vehicle::where(function ($query) use ($path) {
            $query->where('grant_document_path', $path)->orWhere('roadtax_document_path', $path);
        });

        $isRecordedDocument = $isPrivileged
            ? ($claimPathQuery->exists() || $vehiclePathQuery->exists())
            : ($claimPathQuery->where('user_id', $currentUserId)->exists()
                || $vehiclePathQuery->where('user_id', $currentUserId)->exists());

        if (!$isRecordedDocument) {
            abort(403, 'Unauthorized access to this private document.');
        }

        $attachment = app(PrivateAttachmentStorage::class)->retrieve($path);
        if (!$attachment) {
            abort(404, 'File not found on private storage.');
        }

        return response($attachment['contents'], 200, [
            'Content-Type' => $attachment['mime_type'] ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
