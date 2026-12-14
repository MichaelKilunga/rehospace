<?php

namespace App\Support;

use Symfony\Component\Process\Process;

/**
 * Puts a buyer's name on every page of an e-book: a one-page PDF with the text is drawn here,
 * then laid over every page with qpdf (Ubuntu package "qpdf"). Without qpdf the book is sent as it is.
 */
class PdfStamp
{
    public static function available(): bool
    {
        return self::binary() !== null;
    }

    /** @return string|null path of the stamped copy (caller deletes it), or null when stamping is not possible */
    public static function stamp(string $pdfPath, string $line): ?string
    {
        $qpdf = self::binary();
        if (! $qpdf) {
            return null;
        }
        $overlay = tempnam(sys_get_temp_dir(), 'stamp').'.pdf';
        $out = tempnam(sys_get_temp_dir(), 'book').'.pdf';
        file_put_contents($overlay, self::overlay($line));

        $p = new Process([$qpdf, $pdfPath, '--overlay', $overlay, '--repeat=1', '--', $out]);
        $p->setTimeout(120);
        $p->run();
        @unlink($overlay);
        // qpdf exits 3 for warnings with a usable file.
        if (! in_array($p->getExitCode(), [0, 3], true) || ! is_file($out) || filesize($out) === 0) {
            @unlink($out);

            return null;
        }

        return $out;
    }

    /** A minimal A4 PDF with one line of small grey text at the foot of the page. */
    public static function overlay(string $line): string
    {
        $text = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $line) ?: '';
        $text = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $text);
        $stream = "q 0.55 g BT /F1 8 Tf 36 18 Td ($text) Tj ET Q";

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($stream)." >>\nstream\n$stream\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= str_pad((string) $o, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    private static function binary(): ?string
    {
        foreach (['/usr/bin/qpdf', '/usr/local/bin/qpdf'] as $b) {
            if (is_executable($b)) {
                return $b;
            }
        }

        return null;
    }
}
