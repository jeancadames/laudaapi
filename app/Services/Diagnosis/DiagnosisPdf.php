<?php

namespace App\Services\Diagnosis;

/** A4 text reports using the standard PDF fonts. No browser, remote resources or temporary files. */
final class DiagnosisPdf
{
    public function render(string $title, array $lines): string
    {
        $print = static function (string $text): string {
            $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

            return preg_replace('/[\x00-\x1f\x7f]/', ' ', $encoded === false ? '' : $encoded);
        };
        $escape = static fn (string $s): string => strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $wrapped = [];
        foreach ($lines as $line) {
            foreach (preg_split('/\R/u', (string) $line) as $paragraph) {
                array_push($wrapped, ...explode("\n", wordwrap($print($paragraph), 78, "\n", true)));
            }
        }
        while ($wrapped && end($wrapped) === '') array_pop($wrapped);
        $pages = array_chunk($wrapped ?: [''], 46);
        $last = count($pages) - 1;
        if ($last > 0 && count($pages[$last]) < 5) {
            $pages[$last] = [...array_splice($pages[$last-1], -5), ...$pages[$last]];
        }
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>'];
        $kids = [];
        foreach ($pages as $index => $page) {
            $id = count($objects) + 1;
            $kids[] = "$id 0 R";
            $stream = 'BT /F1 13 Tf 0.08 0.23 0.32 rg 44 792 Td (LAUDA 360) Tj 0 -20 Td ('.$escape($print($title)).") Tj /F1 10 Tf 0 g 15 TL 0 -30 Td\n";
            foreach ($page as $line) {
                $stream .= '('.$escape($line).") Tj T*\n";
            }
            $stream .= 'ET BT /F1 9 Tf 44 35 Td ('.($index + 1).' / '.count($pages).") Tj ET\n";
            $objects[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($id + 1).' 0 R >>';
            $objects[$id + 1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }
        $objects[2] = '<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ', $kids).'] >>';
        $pdf = "%PDF-1.4\n";
        $xref = "0000000000 65535 f \n";
        foreach ($objects as $id => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "$id 0 obj\n$object\nendobj\n";
        }
        $offset = strlen($pdf);
        $count = count($objects) + 1;

        return $pdf."xref\n0 $count\n".$xref."trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$offset\n%%EOF\n";
    }
}
