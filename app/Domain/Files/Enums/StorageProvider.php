<?php

namespace App\Domain\Files\Enums;

/**
 * The online storage a company can connect. Some are connected by signing
 * in (through an app the platform registered with them), the others by
 * entering a key.
 */
enum StorageProvider: string
{
    case GoogleDrive = 'google_drive';
    case OneDrive = 'onedrive';
    case Dropbox = 'dropbox';
    case Box = 'box';
    case AmazonS3 = 's3';
    case GoogleCloud = 'google_cloud';
    case Azure = 'azure';
    case CloudflareR2 = 'r2';
    case Backblaze = 'backblaze';
    case Wasabi = 'wasabi';

    public function label(): string
    {
        return match ($this) {
            self::GoogleDrive => 'Google Drive',
            self::OneDrive => 'Microsoft OneDrive / SharePoint',
            self::Dropbox => 'Dropbox',
            self::Box => 'Box',
            self::AmazonS3 => 'Amazon S3',
            self::GoogleCloud => 'Google Cloud Storage',
            self::Azure => 'Microsoft Azure Blob Storage',
            self::CloudflareR2 => 'Cloudflare R2',
            self::Backblaze => 'Backblaze B2',
            self::Wasabi => 'Wasabi',
        };
    }

    public function signsIn(): bool
    {
        return in_array($this, [self::GoogleDrive, self::OneDrive, self::Dropbox, self::Box], true);
    }

    /**
     * What the form asks for, in order. The key and secret are kept with
     * the credentials, the rest with the settings.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return match ($this) {
            self::OneDrive => ['site'],
            self::GoogleDrive, self::Dropbox, self::Box => [],
            self::AmazonS3, self::Backblaze, self::Wasabi => ['bucket', 'region', 'key', 'secret'],
            self::GoogleCloud => ['bucket', 'key', 'secret'],
            self::CloudflareR2 => ['bucket', 'account', 'key', 'secret'],
            self::Azure => ['bucket', 'account', 'secret'],
        };
    }

    /**
     * @return list<string>
     */
    public static function signInValues(): array
    {
        return array_values(array_map(fn (self $p) => $p->value, array_filter(self::cases(), fn (self $p) => $p->signsIn())));
    }

    /**
     * @return list<string>
     */
    public static function keyValues(): array
    {
        return array_values(array_map(fn (self $p) => $p->value, array_filter(self::cases(), fn (self $p) => ! $p->signsIn())));
    }
}
