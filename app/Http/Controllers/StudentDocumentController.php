<?php

namespace App\Http\Controllers;

use App\Models\RolePermission;
use App\Models\Student;
use App\Models\StudentDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentDocumentController extends Controller
{
    /**
     * Upload and save a student document in private storage.
     */
    public function store(Request $request, string $id): RedirectResponse
    {
        $this->authorizeStudentAccess('create');

        $student = Student::where('id', $id)->orWhere('nisn', $id)->firstOrFail();

        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png,webp',
                'max:10240',
            ],
            'category' => [
                'required',
                'string',
                'in:kk,ijazah',
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'document_id' => ['nullable', 'integer'],
        ], [
            'file.required' => 'Berkas dokumen wajib dipilih.',
            'file.mimes' => 'Format berkas harus berupa PDF, JPG, JPEG, PNG, atau WEBP.',
            'file.max' => 'Ukuran berkas tidak boleh lebih dari 10 MB.',
            'category.required' => 'Kategori dokumen wajib ditentukan.',
            'category.in' => 'Kategori dokumen siswa harus KK atau Ijazah.',
        ]);

        $file = $request->file('file');
        $category = $validated['category'];
        $documentId = ! empty($validated['document_id']) ? (int) $validated['document_id'] : null;

        $title = ! empty($validated['title']) ? trim($validated['title']) : match ($category) {
            'kk' => 'Kartu Keluarga (KK)',
            'ijazah' => 'Ijazah',
            default => $file->getClientOriginalName(),
        };

        $existing = null;
        if ($documentId) {
            $existing = StudentDocument::where('student_id', $student->id)
                ->where('id', $documentId)
                ->first();
        }

        if (! $existing) {
            $existing = StudentDocument::where('student_id', $student->id)
                ->where('category', $category)
                ->latest('id')
                ->first();
        }

        if ($existing && $existing->file_path && Storage::disk('local')->exists($existing->file_path)) {
            Storage::disk('local')->delete($existing->file_path);
        }

        $dupQuery = StudentDocument::where('student_id', $student->id)
            ->where('category', $category);
        if ($existing) {
            $dupQuery->where('id', '!=', $existing->id);
        }
        foreach ($dupQuery->get() as $dup) {
            if ($dup->file_path && Storage::disk('local')->exists($dup->file_path)) {
                Storage::disk('local')->delete($dup->file_path);
            }
            $dup->delete();
        }

        $isImage = str_starts_with($file->getMimeType() ?: '', 'image/') ||
            in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true);

        $directory = "documents/students/{$student->id}";

        if ($isImage) {
            $randomFileName = Str::random(40).'.jpg';
            $path = "{$directory}/{$randomFileName}";
            $absolutePath = Storage::disk('local')->path($path);

            $this->compressAndSaveAsJpeg($file->getRealPath(), $absolutePath, 1600, 1600, 82);

            $storedFileName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.jpg';
            $storedFileSize = file_exists($absolutePath) ? filesize($absolutePath) : $file->getSize();
            $storedMime = 'image/jpeg';
        } else {
            $extension = $file->getClientOriginalExtension() ?: 'bin';
            $randomFileName = Str::random(40).'.'.$extension;
            $path = $file->storeAs($directory, $randomFileName, 'local');

            $storedFileName = $file->getClientOriginalName();
            $storedFileSize = $file->getSize();
            $storedMime = $file->getMimeType();
        }

        $isReplacement = (bool) $existing;

        if ($existing) {
            $existing->update([
                'title' => $title,
                'file_path' => $path,
                'file_name' => $storedFileName,
                'file_size' => $storedFileSize,
                'mime_type' => $storedMime,
                'category' => $category,
            ]);
            $existing->touch();
        } else {
            StudentDocument::create([
                'student_id' => $student->id,
                'category' => $category,
                'title' => $title,
                'file_path' => $path,
                'file_name' => $storedFileName,
                'file_size' => $storedFileSize,
                'mime_type' => $storedMime,
            ]);
        }

        $actionMessage = $isReplacement ? "Dokumen {$title} berhasil diperbarui." : "Dokumen {$title} berhasil diunggah.";

        return back()->with('success', $actionMessage);
    }

    /**
     * Preview a student document inline (PDF / Images).
     */
    public function preview(string $id, string $documentId): BinaryFileResponse
    {
        $this->authorizeStudentAccess('view');

        $student = Student::where('id', $id)->orWhere('nisn', $id)->firstOrFail();
        $document = StudentDocument::where('student_id', $student->id)->findOrFail($documentId);

        if (! Storage::disk('local')->exists($document->file_path)) {
            abort(404, 'Berkas fisik dokumen tidak ditemukan di server.');
        }

        $absolutePath = Storage::disk('local')->path($document->file_path);

        return response()->file($absolutePath, [
            'Content-Type' => $document->mime_type ?? 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.addslashes($document->file_name).'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => 'Sun, 02 Jan 1990 00:00:00 GMT',
        ]);
    }

    /**
     * Download a student document securely.
     */
    public function download(string $id, string $documentId): StreamedResponse
    {
        $this->authorizeStudentAccess('export');

        $student = Student::where('id', $id)->orWhere('nisn', $id)->firstOrFail();
        $document = StudentDocument::where('student_id', $student->id)->findOrFail($documentId);

        if (! Storage::disk('local')->exists($document->file_path)) {
            abort(404, 'Berkas fisik dokumen tidak ditemukan di server.');
        }

        return Storage::disk('local')->download(
            $document->file_path,
            $document->file_name,
            [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => 'Sun, 02 Jan 1990 00:00:00 GMT',
            ]
        );
    }

    /**
     * Delete a student document and remove its file from private storage.
     */
    public function destroy(string $id, string $documentId): RedirectResponse
    {
        $this->authorizeStudentAccess('delete');

        $student = Student::where('id', $id)->orWhere('nisn', $id)->firstOrFail();
        $document = StudentDocument::where('student_id', $student->id)->findOrFail($documentId);

        if (Storage::disk('local')->exists($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }

        $title = $document->title;
        $document->delete();

        return back()->with('success', "Dokumen {$title} berhasil dihapus.");
    }

    /**
     * Authorize user access to student documents based on student_data permissions.
     */
    private function authorizeStudentAccess(string $action = 'view'): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $roleName = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($roleName, ['superadmin', 'admin'], true)) {
            return;
        }

        if ($action === 'view') {
            if (! RolePermission::canAccess($user, 'student_data', 'view')) {
                abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk melihat dokumen siswa.');
            }
        } elseif ($action === 'create' || $action === 'update') {
            $canModify = RolePermission::canAccess($user, 'student_data', 'update')
                || RolePermission::canAccess($user, 'student_data', 'create');
            if (! $canModify) {
                abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk mengunggah atau memperbarui dokumen siswa.');
            }
        } elseif ($action === 'delete') {
            $canDelete = RolePermission::canAccess($user, 'student_data', 'delete')
                || RolePermission::canAccess($user, 'student_data', 'update');
            if (! $canDelete) {
                abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk menghapus dokumen siswa.');
            }
        } elseif ($action === 'export') {
            $canExport = RolePermission::canAccess($user, 'student_data', 'export')
                || RolePermission::canAccess($user, 'student_data', 'view');
            if (! $canExport) {
                abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk mengunduh dokumen siswa.');
            }
        }
    }

    /**
     * Compress and store image uploads as JPEG using PHP GD when available.
     */
    private function compressAndSaveAsJpeg(string $sourcePath, string $targetPath, int $maxWidth = 1600, int $maxHeight = 1600, int $quality = 82): bool
    {
        $dir = dirname($targetPath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        if (! extension_loaded('gd') || ! file_exists($sourcePath)) {
            return @copy($sourcePath, $targetPath);
        }

        $imageInfo = @getimagesize($sourcePath);
        if (! $imageInfo) {
            return @copy($sourcePath, $targetPath);
        }

        [$origWidth, $origHeight, $imageType] = $imageInfo;

        $sourceImage = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : null,
            default => null,
        };

        if (! $sourceImage) {
            return @copy($sourcePath, $targetPath);
        }

        $width = $origWidth;
        $height = $origHeight;
        if ($width > $maxWidth || $height > $maxHeight) {
            if ($width / $height > $maxWidth / $maxHeight) {
                $height = (int) round(($height * $maxWidth) / $width);
                $width = $maxWidth;
            } else {
                $width = (int) round(($width * $maxHeight) / $height);
                $height = $maxHeight;
            }
        }

        $targetImage = imagecreatetruecolor($width, $height);

        $white = imagecolorallocate($targetImage, 255, 255, 255);
        imagefilledrectangle($targetImage, 0, 0, $width, $height, $white);

        imagecopyresampled($targetImage, $sourceImage, 0, 0, 0, 0, $width, $height, $origWidth, $origHeight);

        $saved = imagejpeg($targetImage, $targetPath, $quality);

        imagedestroy($sourceImage);
        imagedestroy($targetImage);

        return $saved;
    }
}
