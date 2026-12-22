<?php

declare(strict_types=1);

namespace App\Services;

use ErrorException;
use XMLReader;
use ZipArchive;

final class DocxInspector
{
    private const int XML_LIMIT = 8 * 1024 * 1024;

    private const string CONTENT_TYPES_NS = 'http://schemas.openxmlformats.org/package/2006/content-types';

    private const string MAIN_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';

    public function accepts(string $path): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            return false;
        }

        try {
            if ($zip->numFiles > 1000) {
                return false;
            }

            $seen = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! $stat || ($stat['encryption_method'] ?? null) !== ZipArchive::EM_NONE) {
                    return false;
                }

                $name = strtolower($stat['name']);
                $total += $stat['size'];
                if ($total > 50 * 1024 * 1024 || isset($seen[$name])
                    || preg_match('~^/|//|[:\\\\\x00-\x1f]|(?:^|/)\.{1,2}(?:/|$)|vba(project|data)~', $name)) {
                    return false;
                }
                $seen[$name] = true;
            }

            foreach (['[Content_Types].xml', '_rels/.rels', 'word/document.xml'] as $part) {
                $stat = $zip->statName($part);
                if (! $stat || ! $stat['size'] || $stat['size'] > self::XML_LIMIT) {
                    return false;
                }
                $stream = $zip->getStreamIndex($stat['index']);
                if (! $stream) {
                    return false;
                }
                try {
                    $xml = stream_get_contents($stream, self::XML_LIMIT + 1);
                } finally {
                    fclose($stream);
                }

                if ($xml === false || strlen($xml) !== $stat['size'] || ! $this->validXml($part, $xml)) {
                    return false;
                }
            }

            return true;
        } catch (ErrorException) {
            // libzip can report truncated entries as stream warnings.
            return false;
        } finally {
            $zip->close();
        }
    }

    private function validXml(string $part, string $xml): bool
    {
        if (str_contains($xml, "\0") || stripos($xml, '<!DOCTYPE') !== false) {
            return false;
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $reader = XMLReader::XML($xml, 'UTF-8', LIBXML_NONET);
            $valid = false;
            $main = false;
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    return false;
                }
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                if ($reader->depth === 0) {
                    $valid = match ($part) {
                        '[Content_Types].xml' => $reader->localName === 'Types'
                            && $reader->namespaceURI === self::CONTENT_TYPES_NS,
                        '_rels/.rels' => $reader->localName === 'Relationships'
                            && $reader->namespaceURI === 'http://schemas.openxmlformats.org/package/2006/relationships',
                        'word/document.xml' => $reader->localName === 'document' && in_array($reader->namespaceURI, [
                            'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                            'http://purl.oclc.org/ooxml/wordprocessingml/main',
                        ], true),
                    };
                }

                if ($part === '[Content_Types].xml' && $reader->depth === 1) {
                    $type = $reader->getAttribute('ContentType') ?? '';
                    if (preg_match('/macroenabled|vba/i', $type)) {
                        return false;
                    }
                    if ($reader->getAttribute('PartName') === '/word/document.xml') {
                        if ($main || $reader->localName !== 'Override'
                            || $reader->namespaceURI !== self::CONTENT_TYPES_NS || $type !== self::MAIN_TYPE) {
                            return false;
                        }
                        $main = true;
                    }
                }
            }

            return $valid && ($part !== '[Content_Types].xml' || $main) && ! libxml_get_errors();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
