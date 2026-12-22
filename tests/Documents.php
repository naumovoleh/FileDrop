<?php

declare(strict_types=1);

namespace Tests;

use ZipArchive;

final class Documents
{
    public static function pdf(int $size = 0): string
    {
        $pdf = "%PDF-1.4\n";
        $xref = "xref\n0 4\n0000000000 65535 f \n";
        foreach ([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << >> >>',
        ] as $id => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "$id 0 obj\n$object\nendobj\n";
        }

        $end = $xref."trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";

        return str_pad($pdf.$end, $size, ' ');
    }

    public static function docx(array $parts = [], int $size = 0, bool $encrypt = false): string
    {
        $parts += [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
            </Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
            </Relationships>',
            'word/document.xml' => '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
                <w:body><w:p><w:r><w:t>Hello</w:t></w:r></w:p></w:body>
            </w:document>',
        ];

        $path = tempnam(sys_get_temp_dir(), 'docx');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::OVERWRITE);
            foreach (array_filter($parts) as $name => $contents) {
                if (is_resource($contents)) {
                    $zip->addFile(stream_get_meta_data($contents)['uri'], $name);
                } else {
                    $zip->addFromString($name, $contents);
                }
            }
            if ($encrypt) {
                $zip->setEncryptionName('word/document.xml', ZipArchive::EM_AES_256, 'test');
            }
            if ($size) {
                $zip->close();
                $zip->open($path);
                // A stored member adds local and central headers plus two names.
                $overhead = 30 + 46 + 2 * strlen('padding.bin');
                $zip->addFromString('padding.bin', str_repeat('x', $size - filesize($path) - $overhead));
                $zip->setCompressionName('padding.bin', ZipArchive::CM_STORE);
            }
            $zip->close();

            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }
}
