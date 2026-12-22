<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

class UploadScanner
{
    public function available(): bool
    {
        $binary = config('supportdesk.clamav_binary');

        return is_string($binary) && str_starts_with($binary, '/') && is_executable($binary) && function_exists('proc_open');
    }

    public function verify(UploadedFile $file): void
    {
        if (! $this->available()) {
            throw ValidationException::withMessages(['attachments' => 'File safety checks are unavailable. Remove the attachments to continue.']);
        }

        try {
            $process = new Process([config('supportdesk.clamav_binary'), '--no-summary', '--', $file->getPathname()], timeout: 12);
            $result = $process->run();
        } catch (RuntimeException) {
            $result = 2;
        }

        if ($result !== 0) {
            throw ValidationException::withMessages(['attachments' => $result === 1
                ? 'An attachment did not pass the safety check.'
                : 'File safety checks are unavailable. Remove the attachments to continue.']);
        }
    }
}
