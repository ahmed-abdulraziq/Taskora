<?php

namespace App\Domain\Files\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Scans each upload with ClamAV before it's stored (H9), when
 * TASKORA_CLAMAV gives clamd's address. A file with a virus is refused.
 * While clamd can't be reached every upload is refused too, so once the
 * scan is on nothing is stored without it.
 */
class VirusScan
{
    public function enabled(): bool
    {
        return filled(config('taskora.files.clamav'));
    }

    /**
     * @throws ValidationException
     */
    public function check(UploadedFile $upload, string $field = 'file'): void
    {
        if (! $this->enabled()) {
            return;
        }

        $name = $upload->getClientOriginalName();

        try {
            $found = $this->scan((string) $upload->getRealPath());
        } catch (RuntimeException $e) {
            report($e);

            throw ValidationException::withMessages([$field => __('files.errors.scan_failed')]);
        }

        if ($found !== null) {
            Log::warning('Upload refused: ClamAV found '.$found.'.', ['name' => $name]);

            throw ValidationException::withMessages([$field => __('files.errors.infected', ['name' => $name])]);
        }
    }

    /**
     * Sends the file to clamd with INSTREAM. Returns the name of what it
     * found, or null when the file is clean.
     *
     * @throws RuntimeException when clamd can't be reached or can't scan the file
     */
    public function scan(string $path): ?string
    {
        $address = (string) config('taskora.files.clamav');
        $timeout = max(1, (int) config('taskora.files.clamav_timeout'));
        $socket = @stream_socket_client($address, $code, $message, $timeout);

        if ($socket === false) {
            throw new RuntimeException("Can't reach ClamAV at {$address}: {$message}");
        }

        try {
            stream_set_timeout($socket, $timeout);
            $sent = $this->send($socket, $path);
            $reply = trim((string) @stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($socket);
        }

        if ($reply === 'stream: OK' && $sent) {
            return null;
        }

        if (preg_match('/^stream: (.+) FOUND$/', $reply, $match) === 1) {
            return $match[1];
        }

        throw new RuntimeException('ClamAV could not scan the file: '.($reply === '' ? 'no answer' : $reply));
    }

    /**
     * Streams the file in chunks, each after its length, then a zero
     * length. Returns false when clamd stopped reading part way, as it
     * does past its StreamMaxLength; its reply then says why.
     *
     * @param  resource  $socket
     */
    private function send($socket, string $path): bool
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            throw new RuntimeException("Can't read the upload at {$path}.");
        }

        try {
            if (! $this->write($socket, "zINSTREAM\0")) {
                return false;
            }

            while (($chunk = fread($file, 65536)) !== false && $chunk !== '') {
                if (! $this->write($socket, pack('N', strlen($chunk)).$chunk)) {
                    return false;
                }
            }

            return $this->write($socket, pack('N', 0));
        } finally {
            fclose($file);
        }
    }

    /**
     * @param  resource  $socket
     */
    private function write($socket, string $data): bool
    {
        while ($data !== '') {
            $written = @fwrite($socket, $data);

            if ($written === false || $written === 0) {
                return false;
            }

            $data = substr($data, $written);
        }

        return true;
    }
}
