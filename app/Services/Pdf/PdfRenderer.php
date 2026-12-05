<?php

namespace App\Services\Pdf;

use ArPHP\I18N\Arabic;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/**
 * Renders Blade views to PDF with the Cairo font. dompdf has no Arabic shaping
 * or bidi, so Arabic runs are shaped (joined glyphs, visual order) with ar-php
 * before rendering; RTL templates lay out their columns right-to-left themselves.
 */
class PdfRenderer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data, string $locale): string
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $html = view($view, $data + ['rtl' => $locale === 'ar', 'locale' => $locale])->render();
        } finally {
            app()->setLocale($previous);
        }

        File::ensureDirectoryExists(storage_path('fonts'));

        return Pdf::loadHTML($this->shapeArabic($html))
            ->setPaper('a4')
            ->setOptions([
                'defaultFont' => 'Cairo',
                'isRemoteEnabled' => false,
                'isFontSubsettingEnabled' => true,
                'chroot' => base_path(),
                'fontDir' => storage_path('fonts'),
                'fontCache' => storage_path('fonts'),
            ])
            ->output();
    }

    public function shapeArabic(string $html): string
    {
        $arabic = new Arabic;
        $positions = $arabic->arIdentify($html);

        for ($i = count($positions) - 1; $i >= 0; $i -= 2) {
            $start = $positions[$i - 1];
            $length = $positions[$i] - $start;
            $html = substr_replace($html, $arabic->utf8Glyphs(substr($html, $start, $length), 2000, false), $start, $length);
        }

        return $html;
    }
}
