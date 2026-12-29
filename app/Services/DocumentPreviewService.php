<?php
declare(strict_types=1);

class DocumentPreviewService
{
    private const MAX_TEXT_BYTES = 524288; // 512 KB

    private const INLINE_MIMES = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
    ];

    public static function isInlineStreamable(string $ext): bool
    {
        return isset(self::INLINE_MIMES[strtolower($ext)]);
    }

    public function streamInline(string $target, string $ext): bool
    {
        $extLower = strtolower($ext);
        if (!isset(self::INLINE_MIMES[$extLower]) || !is_file($target) || is_link($target)) {
            return false;
        }
        $mime = self::INLINE_MIMES[$extLower];
        $name = basename($target);
        $asciiName = str_replace(['"', "\\", "\r", "\n"], '', $name);

        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Disposition: inline; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . (int)filesize($target));
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        readfile($target);
        return true;
    }

    public function extractPreviewData(string $target): array
    {
        $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        $name = basename($target);
        $size = is_file($target) ? (int)filesize($target) : 0;

        if (isset(self::INLINE_MIMES[$ext])) {
            return [
                'ok' => true,
                'kind' => $ext === 'pdf' ? 'pdf' : 'image',
                'name' => $name,
                'size' => $size,
                'ext' => $ext,
            ];
        }

        if ($ext === 'txt' || $ext === 'rtf') {
            return $this->readTextPreview($target, $name, $size, $ext);
        }

        if ($ext === 'csv') {
            return $this->readCsvPreview($target, $name, $size);
        }

        if (!class_exists('ZipArchive')) {
            return [
                'ok' => true,
                'kind' => 'binary',
                'name' => $name,
                'size' => $size,
                'ext' => $ext,
                'message' => 'Ekstensi ZipArchive tidak aktif untuk pratinjau dokumen Office/ZIP.',
            ];
        }

        return match ($ext) {
            'docx' => $this->readDocxPreview($target, $name, $size),
            'xlsx' => $this->readXlsxPreview($target, $name, $size),
            'pptx' => $this->readPptxPreview($target, $name, $size),
            'odt', 'ods', 'odp' => $this->readOdfPreview($target, $name, $size, $ext),
            'zip' => $this->readZipPreview($target, $name, $size),
            default => [
                'ok' => true,
                'kind' => 'binary',
                'name' => $name,
                'size' => $size,
                'ext' => $ext,
                'message' => 'Pratinjau langsung belum tersedia untuk format .' . $ext . '. Silakan gunakan Unduh atau Edit Lokal.',
            ],
        };
    }

    private function readTextPreview(string $target, string $name, int $size, string $ext): array
    {
        $fp = fopen($target, 'rb');
        if ($fp === false) {
            return ['ok' => false, 'error' => 'Gagal membaca berkas'];
        }
        $raw = (string)fread($fp, self::MAX_TEXT_BYTES);
        $truncated = !feof($fp);
        fclose($fp);

        if ($ext === 'rtf') {
            $raw = preg_replace('/\{\\\\[^{}]*\}|\\\\[a-z]+\d*\s?|[{}]/i', '', $raw) ?? $raw;
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252,ISO-8859-1');
        }

        return [
            'ok' => true,
            'kind' => 'text',
            'name' => $name,
            'size' => $size,
            'ext' => $ext,
            'truncated' => $truncated,
            'text' => $raw,
        ];
    }

    private function readCsvPreview(string $target, string $name, int $size): array
    {
        $fp = fopen($target, 'rb');
        if ($fp === false) {
            return ['ok' => false, 'error' => 'Gagal membaca berkas CSV'];
        }
        $first = fgets($fp);
        rewind($fp);
        $delim = (is_string($first) && substr_count($first, ';') > substr_count($first, ',')) ? ';' : ',';
        $rows = [];
        while (($row = fgetcsv($fp, 0, $delim, '"', '\\')) !== false) {
            if (count($rows) === 0 && isset($row[0])) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$row[0]) ?? (string)$row[0];
            }
            $rows[] = $row;
            if (count($rows) >= 500) {
                break;
            }
        }
        fclose($fp);
        return [
            'ok' => true,
            'kind' => 'table',
            'name' => $name,
            'size' => $size,
            'ext' => 'csv',
            'rows' => $rows,
        ];
    }

    private function readDocxPreview(string $target, string $name, int $size): array
    {
        $zip = new ZipArchive();
        if ($zip->open($target) !== true) {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => 'docx', 'message' => 'Berkas DOCX tidak dapat dibuka sebagai arsip XML.'];
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if (!is_string($xml) || $xml === '') {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => 'docx', 'message' => 'Isi dokumen DOCX kosong atau tidak standar.'];
        }

        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$loaded) {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => 'docx', 'message' => 'Gagal mem-parsing XML DOCX.'];
        }

        $blocks = [];
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        foreach ($xpath->query('//w:body/w:p | //w:body/w:tbl') ?: [] as $node) {
            if ($node->localName === 'p') {
                $styleNode = $xpath->query('./w:pPr/w:pStyle', $node)->item(0);
                $styleVal = strtolower((string)($styleNode?->attributes?->getNamedItem('val')?->nodeValue ?? ''));
                $jcNode = $xpath->query('./w:pPr/w:jc', $node)->item(0);
                $align = strtolower((string)($jcNode?->attributes?->getNamedItem('val')?->nodeValue ?? 'left'));
                if (!in_array($align, ['left', 'center', 'right', 'justify'], true)) {
                    $align = 'left';
                }

                $runs = [];
                $plainParts = [];
                foreach ($xpath->query('./w:r', $node) ?: [] as $rNode) {
                    $tParts = [];
                    foreach ($xpath->query('.//w:t', $rNode) ?: [] as $t) {
                        $tParts[] = $t->textContent;
                    }
                    $txt = implode('', $tParts);
                    if ($txt === '') {
                        continue;
                    }
                    $bold = $xpath->query('./w:rPr/w:b[not(@w:val="0") and not(@w:val="false")]', $rNode)->length > 0;
                    $italic = $xpath->query('./w:rPr/w:i[not(@w:val="0") and not(@w:val="false")]', $rNode)->length > 0;
                    $runs[] = ['text' => $txt, 'bold' => $bold, 'italic' => $italic];
                    $plainParts[] = $txt;
                }
                $plain = trim(implode('', $plainParts));
                if ($plain === '') {
                    continue;
                }
                $isHeading = str_contains($styleVal, 'heading') || str_contains($styleVal, 'title');
                $blocks[] = [
                    'type' => $isHeading ? 'heading' : 'paragraph',
                    'align' => $align,
                    'runs' => $runs,
                ];
            } elseif ($node->localName === 'tbl') {
                $rows = [];
                foreach ($xpath->query('./w:tr', $node) ?: [] as $tr) {
                    $cells = [];
                    foreach ($xpath->query('./w:tc', $tr) ?: [] as $tc) {
                        $cellLines = [];
                        foreach ($xpath->query('./w:p', $tc) ?: [] as $cp) {
                            $cpParts = [];
                            foreach ($xpath->query('.//w:t', $cp) ?: [] as $t) {
                                $cpParts[] = $t->textContent;
                            }
                            $cl = trim(implode('', $cpParts));
                            if ($cl !== '') {
                                $cellLines[] = $cl;
                            }
                        }
                        $cells[] = implode("\n", $cellLines);
                    }
                    if (!empty($cells)) {
                        $rows[] = $cells;
                    }
                }
                if (!empty($rows)) {
                    $blocks[] = [
                        'type' => 'table',
                        'rows' => $rows,
                    ];
                }
            }
            if (count($blocks) >= 1200) {
                break;
            }
        }

        return [
            'ok' => true,
            'kind' => 'docx',
            'name' => $name,
            'size' => $size,
            'ext' => 'docx',
            'blocks' => $blocks,
        ];
    }
    private function readXlsxPreview(string $target, string $name, int $size): array
    {
        $zip = new ZipArchive();
        if ($zip->open($target) !== true) {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => 'xlsx', 'message' => 'Berkas XLSX tidak dapat dibuka.'];
        }
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if (!is_string($sheetXml) || $sheetXml === '') {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => 'xlsx', 'message' => 'Sheet utama XLSX tidak ditemukan.'];
        }

        $shared = [];
        if (is_string($sharedXml) && $sharedXml !== '') {
            $sDom = new DOMDocument();
            $prev = libxml_use_internal_errors(true);
            if ($sDom->loadXML($sharedXml, LIBXML_NONET)) {
                $sx = new DOMXPath($sDom);
                $sx->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($sx->query('//x:si') ?: [] as $si) {
                    $txt = [];
                    foreach ($sx->query('.//x:t', $si) ?: [] as $t) {
                        $txt[] = $t->textContent;
                    }
                    $shared[] = implode('', $txt);
                }
            }
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }

        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($sheetXml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$loaded) {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => 'xlsx', 'message' => 'Gagal mem-parsing sheet XLSX.'];
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows = [];
        foreach ($xpath->query('//x:sheetData/x:row') ?: [] as $rowNode) {
            $rowVals = [];
            foreach ($xpath->query('./x:c', $rowNode) ?: [] as $cNode) {
                $ref = (string)($cNode->attributes?->getNamedItem('r')?->nodeValue ?? '');
                $colIdx = $this->colLettersToIndex(preg_replace('/\d+/', '', $ref) ?? '');
                while (count($rowVals) < $colIdx) {
                    $rowVals[] = '';
                }
                $type = (string)($cNode->attributes?->getNamedItem('t')?->nodeValue ?? '');
                $valNode = $xpath->query('./x:v', $cNode)->item(0);
                $isNode = $xpath->query('./x:is/x:t', $cNode)->item(0);
                $val = '';
                if ($type === 's' && $valNode !== null) {
                    $val = $shared[(int)$valNode->textContent] ?? '';
                } elseif ($type === 'inlineStr' && $isNode !== null) {
                    $val = $isNode->textContent;
                } elseif ($valNode !== null) {
                    $val = $valNode->textContent;
                }
                $rowVals[$colIdx] = $val;
            }
            $rows[] = $rowVals;
            if (count($rows) >= 300) {
                break;
            }
        }

        return [
            'ok' => true,
            'kind' => 'table',
            'name' => $name,
            'size' => $size,
            'ext' => 'xlsx',
            'rows' => empty($rows) ? [['(Sheet kosong)']] : $rows,
        ];
    }

    private function colLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        if ($letters === '') {
            return 0;
        }
        $idx = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $idx - 1);
    }

    private function readPptxPreview(string $target, string $name, int $size): array
    {
        $zip = new ZipArchive();
        if ($zip->open($target) !== true) {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => 'pptx', 'message' => 'Berkas PPTX tidak dapat dibuka.'];
        }
        $slideFiles = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $sName = (string)$zip->getNameIndex($i);
            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $sName, $m)) {
                $slideFiles[(int)$m[1]] = $sName;
            }
        }
        ksort($slideFiles);

        $slides = [];
        foreach ($slideFiles as $num => $sFile) {
            $xml = $zip->getFromName($sFile);
            if (!is_string($xml) || $xml === '') {
                continue;
            }
            $dom = new DOMDocument();
            $prev = libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($xml, LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            if (!$loaded) {
                continue;
            }
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
            $lines = [];
            foreach ($xpath->query('//a:p') ?: [] as $p) {
                $parts = [];
                foreach ($xpath->query('.//a:t', $p) ?: [] as $t) {
                    $parts[] = $t->textContent;
                }
                $line = trim(implode('', $parts));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            $slides[] = ['number' => $num, 'lines' => $lines];
            if (count($slides) >= 100) {
                break;
            }
        }
        $zip->close();

        return [
            'ok' => true,
            'kind' => 'slides',
            'name' => $name,
            'size' => $size,
            'ext' => 'pptx',
            'slides' => $slides,
        ];
    }

    private function readOdfPreview(string $target, string $name, int $size, string $ext): array
    {
        $zip = new ZipArchive();
        if ($zip->open($target) !== true) {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => $ext, 'message' => 'Berkas OpenDocument tidak dapat dibuka.'];
        }
        $xml = $zip->getFromName('content.xml');
        $zip->close();
        if (!is_string($xml) || $xml === '') {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => $ext, 'message' => 'Isi content.xml tidak ditemukan.'];
        }
        $plain = trim(html_entity_decode(strip_tags(str_replace(['</text:p>', '</text:h>', '</table:table-row>'], "\n", $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8'));
        return [
            'ok' => true,
            'kind' => 'text',
            'name' => $name,
            'size' => $size,
            'ext' => $ext,
            'text' => $plain !== '' ? $plain : '(Dokumen kosong)',
        ];
    }

    private function readZipPreview(string $target, string $name, int $size): array
    {
        $zip = new ZipArchive();
        if ($zip->open($target) !== true) {
            return ['ok' => true, 'kind' => 'binary', 'name' => $name, 'size' => $size, 'ext' => 'zip', 'message' => 'Arsip ZIP tidak dapat dibuka.'];
        }
        $entries = [];
        $limit = min($zip->numFiles, 300);
        for ($i = 0; $i < $limit; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat)) {
                continue;
            }
            $entries[] = [
                'name' => (string)($stat['name'] ?? ''),
                'size' => (int)($stat['size'] ?? 0),
            ];
        }
        $total = $zip->numFiles;
        $zip->close();

        return [
            'ok' => true,
            'kind' => 'zip',
            'name' => $name,
            'size' => $size,
            'ext' => 'zip',
            'total' => $total,
            'entries' => $entries,
        ];
    }
}
