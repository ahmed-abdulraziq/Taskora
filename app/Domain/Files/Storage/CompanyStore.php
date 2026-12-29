<?php

namespace App\Domain\Files\Storage;

/**
 * One company's own storage. Every method throws a StorageException when
 * the storage refuses or can't be reached.
 */
interface CompanyStore
{
    /**
     * Stores a file from this server and returns what finds it again: a
     * key, or the service's own id for it (kept in the path column).
     *
     * @param  string  $name  unique, without slashes
     */
    public function put(string $localPath, string $name, string $mimeType): string;

    /**
     * The whole file, downloaded to a temporary file open at its start.
     *
     * @return resource
     */
    public function read(string $path);

    /**
     * Deletes a file. One that is already gone is fine.
     */
    public function delete(string $path): void;
}
