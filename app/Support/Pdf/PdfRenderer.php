<?php

namespace App\Support\Pdf;

use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Turns an HTML page into a PDF with mPDF (T-507), in IBM Plex Sans
 * Arabic, the app's own Arabic font, which also has Latin letters. mPDF
 * joins Arabic letters and lays out right-to-left text itself, so an
 * Arabic report reads the way it does on screen.
 */
class PdfRenderer
{
    public const FONT = 'plexarabic';

    public function render(string $html, string $title, bool $rtl = false): string
    {
        $mpdf = new Mpdf($this->config());
        $mpdf->SetTitle($title);
        $mpdf->SetCreator(config('app.name'));
        $mpdf->SetDirectionality($rtl ? 'rtl' : 'ltr');
        // Page numbers, centred.
        $mpdf->setFooter('|{PAGENO} / {nbpg}|');
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        $temp = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($temp);

        /** @var array{fontDir: list<string>} $defaults */
        $defaults = (new ConfigVariables)->getDefaults();
        /** @var array{fontdata: array<string, mixed>} $fonts */
        $fonts = (new FontVariables)->getDefaults();

        return [
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $temp,
            'fontDir' => [...$defaults['fontDir'], resource_path('fonts/ibm-plex-sans-arabic')],
            'fontdata' => $fonts['fontdata'] + [
                self::FONT => [
                    'R' => 'IBMPlexSansArabic-Regular.ttf',
                    'B' => 'IBMPlexSansArabic-SemiBold.ttf',
                    'useOTL' => 0xFF,
                ],
            ],
            'default_font' => self::FONT,
            'margin_top' => 14,
            'margin_bottom' => 16,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_footer' => 8,
        ];
    }
}
