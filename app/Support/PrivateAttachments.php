<?php

namespace App\Support;

use App\Models\TicketMessage;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PrivateAttachments
{
    private const TYPES = ['image/png', 'image/jpeg', 'image/webp', 'application/pdf'];

    public function __construct(private UploadScanner $scanner) {}

    public static function rules(): array
    {
        return [
            'attachments' => ['sometimes', 'array', 'max:3'],
            'attachments.*' => ['required', 'file', 'max:2048', 'mimetypes:'.implode(',', self::TYPES)],
        ];
    }

    public function transaction(array $files, Closure $write): mixed
    {
        $staged = [];
        $used = false;

        try {
            foreach ($files as $file) {
                $staged[] = $this->stage($file);
            }

            $result = DB::transaction(function () use ($write, $staged, &$used) {
                $used = false;

                return $write(function (TicketMessage $message) use ($staged, &$used) {
                    $message->attachments()->createMany($staged);
                    $used = true;
                });
            }, attempts: 3);
        } catch (Throwable $exception) {
            $this->discard($staged);

            throw $exception;
        }

        if (! $used) {
            $this->discard($staged);
        }

        return $result;
    }

    private function stage(UploadedFile $file): array
    {
        $type = $file->getMimeType();
        if (! in_array($type, self::TYPES, true) || $file->getSize() > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['attachments' => 'Choose a PNG, JPEG, WebP, or PDF up to 2 MB.']);
        }

        if ($type === 'application/pdf'
            ? ! str_starts_with(file_get_contents($file->getPathname(), length: 8), '%PDF-')
            : ! @getimagesize($file->getPathname())) {
            throw ValidationException::withMessages(['attachments' => 'The attachment is not a valid image or PDF.']);
        }

        $this->scanner->verify($file);
        $key = Storage::disk('local')->putFileAs('ticket-files', $file, (string) Str::uuid());

        if ($key === false) {
            throw ValidationException::withMessages(['attachments' => 'The attachment could not be saved. Try again.']);
        }

        $name = Str::limit(trim(preg_replace('/[\x00-\x1f\x7f\/\\\\]+/', '_', $file->getClientOriginalName())), 150, '');

        return [
            'disk_key' => $key,
            'display_name' => $name !== '' ? $name : 'attachment',
            'media_type' => $type,
            'bytes' => $file->getSize(),
            'scan_state' => 'clean',
        ];
    }

    private function discard(array $staged): void
    {
        foreach ($staged as $file) {
            Storage::disk('local')->delete($file['disk_key']);
        }
    }
}
