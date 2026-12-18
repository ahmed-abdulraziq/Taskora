<?php

namespace App\Domain\Files\Enums;

/**
 * Groups of extensions, for the type filter and the file icons.
 */
enum FileType: string
{
    case Image = 'image';
    case Pdf = 'pdf';
    case Document = 'document';
    case Spreadsheet = 'spreadsheet';
    case Presentation = 'presentation';
    case Video = 'video';
    case Audio = 'audio';
    case Archive = 'archive';
    case Code = 'code';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public function extensions(): array
    {
        return match ($this) {
            self::Image => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'bmp', 'heic', 'avif'],
            self::Pdf => ['pdf'],
            self::Document => ['doc', 'docx', 'odt', 'rtf', 'txt', 'md', 'pages'],
            self::Spreadsheet => ['xls', 'xlsx', 'ods', 'csv', 'numbers'],
            self::Presentation => ['ppt', 'pptx', 'odp', 'key'],
            self::Video => ['mp4', 'mov', 'avi', 'mkv', 'webm', 'm4v'],
            self::Audio => ['mp3', 'wav', 'm4a', 'ogg', 'aac', 'flac'],
            self::Archive => ['zip', 'rar', '7z', 'tar', 'gz', 'tgz'],
            self::Code => ['json', 'xml', 'html', 'css', 'js', 'ts', 'php', 'py', 'sql', 'yml', 'yaml'],
            self::Other => [],
        };
    }

    public static function forExtension(?string $extension): self
    {
        $extension = strtolower((string) $extension);

        foreach (self::cases() as $type) {
            if (in_array($extension, $type->extensions(), true)) {
                return $type;
            }
        }

        return self::Other;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
