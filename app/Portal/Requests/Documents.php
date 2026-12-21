<?php

namespace App\Portal\Requests;

use App\Models\Portal\AuditLog;
use App\Models\Portal\ServiceRequest;
use App\Models\Portal\ServiceRequestFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Service-request documents (may contain employee, medical, disability or death-related information).
 *
 *  - Stored on the PRIVATE disk (storage/app/private, outside public_html) as service-requests/<client>/<yyyy>/<random>,
 *    never under the user-supplied name; the sanitised original name is kept for display only.
 *  - Server-side validation: allowed extensions only (config portal.requests.file_types), the content type is sniffed
 *    and must match the extension, size and count limits, and content checks (no PDF JavaScript / launch actions /
 *    embedded files, no macro-enabled Office packages, images must decode). An optional ClamAV daemon is used when
 *    configured (shared hosting has none).
 *  - Downloads only through authorised controller actions (tenant, request visibility and file visibility checked),
 *    with "no-store" headers, as attachments, and audited. No public URL exists.
 */
class Documents
{
    public const DISK = 'local';

    /** @throws RuntimeException with a translation key on rejection */
    public static function check(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw new RuntimeException('portal.req.file_errors.upload');
        }
        $max = (int) config('portal.requests.max_file_mb', 10) * 1048576;
        if ($file->getSize() <= 0 || $file->getSize() > $max) {
            throw new RuntimeException('portal.req.file_errors.size');
        }
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $types = (array) config('portal.requests.file_types', []);
        if (! isset($types[$ext])) {
            throw new RuntimeException('portal.req.file_errors.type');
        }
        $path = $file->getRealPath();
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, $types[$ext], true)) {
            throw new RuntimeException('portal.req.file_errors.mismatch');
        }
        $head = (string) file_get_contents($path, false, null, 0, 8);
        match ($ext) {
            'pdf' => self::checkPdf($path, $head),
            'docx', 'xlsx' => self::checkOffice($path, $ext),
            default => self::checkImage($path),
        };
        self::scan($path);

        return ['ext' => $ext, 'mime' => $mime === 'application/zip' || $mime === 'application/octet-stream' ? self::officeMime($ext) : $mime];
    }

    protected static function checkPdf(string $path, string $head): void
    {
        if (! str_starts_with($head, '%PDF-')) {
            throw new RuntimeException('portal.req.file_errors.mismatch');
        }
        $body = (string) file_get_contents($path);
        // Active content is refused: documents only.
        if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|OpenAction\s*<<[^>]*?/S\s*/JavaScript)\b#', $body)) {
            throw new RuntimeException('portal.req.file_errors.active');
        }
    }

    protected static function checkOffice(string $path, string $ext): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true || $zip->locateName('[Content_Types].xml') === false) {
            throw new RuntimeException('portal.req.file_errors.mismatch');
        }
        $main = $ext === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
        $bad = $zip->locateName($main) === false;
        for ($i = 0; $i < $zip->numFiles && ! $bad; $i++) {
            $n = strtolower((string) $zip->getNameIndex($i));
            $bad = str_contains($n, 'vbaproject') || str_ends_with($n, '.bin') || str_contains($n, 'activex') || str_contains($n, '..');
        }
        $types = (string) $zip->getFromName('[Content_Types].xml');
        $zip->close();
        if ($bad || stripos($types, 'macroEnabled') !== false) {
            throw new RuntimeException('portal.req.file_errors.active');
        }
    }

    protected static function checkImage(string $path): void
    {
        if (@getimagesize($path) === false) {
            throw new RuntimeException('portal.req.file_errors.mismatch');
        }
    }

    protected static function officeMime(string $ext): string
    {
        return $ext === 'docx' ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    /** ClamAV daemon (INSTREAM) when configured; a detection or an unreachable configured scanner refuses the file. */
    protected static function scan(string $path): void
    {
        $socket = config('portal.requests.clamav');
        if (! $socket) {
            return;
        }
        $s = @stream_socket_client((string) $socket, $errno, $err, 5);
        if (! $s) {
            throw new RuntimeException('portal.req.file_errors.scan');
        }
        fwrite($s, "zINSTREAM\0");
        $fh = fopen($path, 'rb');
        while (! feof($fh)) {
            $chunk = (string) fread($fh, 8192);
            fwrite($s, pack('N', strlen($chunk)).$chunk);
        }
        fclose($fh);
        fwrite($s, pack('N', 0));
        $reply = (string) fgets($s);
        fclose($s);
        if (! str_contains($reply, 'OK') || str_contains($reply, 'FOUND')) {
            throw new RuntimeException('portal.req.file_errors.infected');
        }
    }

    /** A safe display name: no path, no control characters, limited length, extension preserved. */
    public static function displayName(string $name, string $ext): string
    {
        $base = pathinfo(str_replace(['\\', '/'], ' ', $name), PATHINFO_FILENAME);
        $base = trim(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', $base) ?? '', ' ._');

        return mb_substr($base !== '' ? $base : 'document', 0, 120).'.'.$ext;
    }

    /** Validates and stores one file. */
    public static function store(UploadedFile $file, ServiceRequest $request, string $uploaderType, ?int $uploaderId, ?string $label = null,
        string $visibility = 'client', ?int $eventId = null, ?int $replacesId = null): ServiceRequestFile
    {
        $info = self::check($file);
        $path = 'service-requests/'.$request->client_id.'/'.now()->format('Y').'/'.Str::random(40);
        Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));

        return ServiceRequestFile::query()->create([
            'request_id' => $request->id, 'client_id' => $request->client_id, 'event_id' => $eventId,
            'uploader_type' => $uploaderType, 'uploader_id' => $uploaderId,
            'original_name' => self::displayName($file->getClientOriginalName(), $info['ext']), 'extension' => $info['ext'], 'mime' => $info['mime'],
            'size' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'path' => $path,
            'label' => $label !== null ? mb_substr(strip_tags($label), 0, 120) : null, 'visibility' => $visibility, 'replaces_id' => $replacesId,
        ]);
    }

    /**
     * V5.2: the same validated, private storage for other portal modules (support tickets, policy documents).
     * Returns the stored file's attributes; the caller creates its own record.
     */
    public static function storePrivate(UploadedFile $file, string $folder, int $clientId): array
    {
        $info = self::check($file);
        $path = $folder.'/'.$clientId.'/'.now()->format('Y').'/'.Str::random(40);
        Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));

        return ['original_name' => self::displayName($file->getClientOriginalName(), $info['ext']), 'extension' => $info['ext'], 'mime' => $info['mime'],
            'size' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'path' => $path];
    }

    /** V5.2: streams a privately stored file as an attachment with the same no-store / sandbox headers (callers authorise). */
    public static function streamPrivate(string $path, string $name, string $mime): StreamedResponse
    {
        abort_unless($path !== '' && Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->download($path, $name, [
            'Content-Type' => $mime, 'Cache-Control' => 'no-store, private, max-age=0', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /** Streams a file as an attachment (callers authorise first). */
    public static function download(ServiceRequestFile $file, string $actor): StreamedResponse
    {
        abort_unless($file->available() && Storage::disk(self::DISK)->exists($file->path), 404);
        AuditLog::record('request.file_downloaded', $file->client_id, ['request' => $file->request_id, 'file' => $file->id, 'by' => $actor]);

        return Storage::disk(self::DISK)->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime, 'Cache-Control' => 'no-store, private, max-age=0', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /** All available files of a request as one ZIP (WAFA Admin). */
    public static function bundle(ServiceRequest $request): StreamedResponse
    {
        $files = $request->files()->where('status', '!=', 'purged')->get();
        abort_if($files->isEmpty(), 404);
        $tmp = tempnam(sys_get_temp_dir(), 'srb');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $used = [];
        foreach ($files as $f) {
            if (! Storage::disk(self::DISK)->exists($f->path)) {
                continue;
            }
            $name = sprintf('%02d-%s', $f->id, $f->original_name);
            $used[$name] = true;
            $zip->addFromString($name, Storage::disk(self::DISK)->get($f->path));
        }
        $zip->close();
        AuditLog::record('request.bundle_downloaded', $request->client_id, ['request' => $request->id, 'files' => count($used)]);

        return response()->streamDownload(function () use ($tmp) {
            readfile($tmp);
            @unlink($tmp);
        }, $request->reference.'-documents.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private, max-age=0']);
    }

    /** Deletes the stored binaries of requests closed more than N days ago (metadata kept, marked purged). */
    public static function purgeExpired(int $days, bool $dryRun = true): array
    {
        $cut = now()->subDays(max(1, $days));
        $q = ServiceRequestFile::query()->withoutGlobalScopes()->where('status', '!=', 'purged')
            ->whereIn('request_id', ServiceRequest::query()->withoutGlobalScopes()->whereNotNull('closed_at')->where('closed_at', '<', $cut)->select('id'));
        $n = 0;
        foreach ($q->get() as $f) {
            $n++;
            if (! $dryRun) {
                Storage::disk(self::DISK)->delete($f->path);
                $f->forceFill(['status' => 'purged', 'purged_at' => now()])->save();
            }
        }
        if (! $dryRun && $n) {
            AuditLog::record('request.files_purged', null, ['files' => $n, 'days' => $days]);
        }

        return ['files' => $n, 'dry_run' => $dryRun, 'cutoff' => $cut->toDateString()];
    }
}
