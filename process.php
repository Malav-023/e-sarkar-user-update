<?php
header('Content-Type: application/json');

require_once 'db.php';

$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    echo json_encode(['error' => 'Composer dependencies missing.']);
    exit;
}
require_once $autoload;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['document'])) {
    echo json_encode(['error' => 'No file uploaded.']);
    exit;
}

$file    = $_FILES['document'];
$fileTmp = $file['tmp_name'];
$fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if (!in_array($fileExt, ['pdf', 'docx', 'doc'])) {
    echo json_encode(['error' => 'Unsupported file type. Please upload PDF or DOCX.']);
    exit;
}

$pairs = [];

try {
    if ($fileExt === 'docx' || $fileExt === 'doc') {
        $pairs = extractDocxTablePairs($fileTmp);
    } elseif ($fileExt === 'pdf') {
        $pairs = extractPdfTablePairs($fileTmp);
    }
} catch (Exception $e) {
    echo json_encode(['error' => 'Parsing failed: ' . $e->getMessage()]);
    exit;
}

if (empty($pairs)) {
    echo json_encode(['error' => 'Could not extract any data. Make sure the document has a two-column table.']);
    exit;
}

$records = buildUpdateRecords($pairs);

if (empty($records)) {
    echo json_encode(['error' => 'Could not identify any user update blocks in this document.']);
    exit;
}

echo json_encode(['success' => true, 'records' => $records]);
exit;

/* ============================================================
   CORE LOGIC — UPDATE MODE.

   Each document describes one or more "blocks": an existing
   user identified by an e-Sarkar Login ID ("Old User Details"),
   followed by the new values that should replace some/all of
   that user's fields ("New User Details").

   A block is NOT two separate people. It is ONE existing DB
   row (found via the Login ID) plus the new values to write
   into it. We therefore:

     1. Parse the document into blocks the same way as before
        (login id row always starts a new block).
     2. Keep "old" as a read-only reference snapshot.
     3. Merge "new" onto "old" (new value wins when present,
        otherwise the old value is kept) to produce "updated" —
        this is what actually gets edited in the UI and saved.

   Duplicate blocks (table re-rendered across a page break) are
   removed before returning records.
   ============================================================ */
function buildUpdateRecords($pairs) {
    $blocks = [];
    $currentBlock = null; // index into $blocks
    $currentSlot  = 'old'; // 'old' or 'new'

    foreach ($pairs as $pair) {
        $labelLow = strtolower(trim($pair['label']));
        $value    = trim($pair['value']);

        $isLoginId = $value !== ''
                && strpos($labelLow, 'details') === false
                && (
                        strpos($labelLow, 'login id') !== false
                    || strpos($labelLow, 'sarkar login') !== false
                    || strpos($labelLow, 'e-sarkar id') !== false
                );

        $isOldHeading = strpos($labelLow, 'old user detail') !== false
                     || ($value === '' && strpos($labelLow, 'old user') !== false);

        $isNewHeading = strpos($labelLow, 'new user detail') !== false
                     || ($value === '' && strpos($labelLow, 'new user') !== false);

        // A Login ID row always starts a brand new block — this is the
        // existing user we are going to update.
        if ($isLoginId) {
            $blocks[] = [
                'old' => array_merge(initUser(), ['login_id' => $value]),
                'new' => initUser(),
            ];
            $currentBlock = count($blocks) - 1;
            $currentSlot  = 'old';
            continue;
        }

        // Data appeared before any login id row was found — start a
        // block anyway (login_id will be requested manually later).
        if ($currentBlock === null) {
            $blocks[] = [
                'old' => initUser(),
                'new' => initUser(),
            ];
            $currentBlock = count($blocks) - 1;
            $currentSlot  = 'old';
        }

        if ($isOldHeading) { $currentSlot = 'old'; continue; }
        if ($isNewHeading) { $currentSlot = 'new'; continue; }

        if ($value === '') continue; // skip empty heading-like rows

        // Fallback slot detection via label prefix
        if (strpos($labelLow, 'new ') === 0 || strpos($labelLow, 'new user') !== false) {
            $currentSlot = 'new';
        } elseif (strpos($labelLow, 'old ') === 0 || strpos($labelLow, 'old user') !== false) {
            $currentSlot = 'old';
        }

        mapFieldOnto($blocks[$currentBlock][$currentSlot], $labelLow, $value);
    }

    // Remove exact-duplicate blocks (e.g. a table re-rendered across a page break)
    $blocks = dedupeBlocks($blocks);

    // Build final records: old (reference) + updated (new merged onto old)
    $records = [];
    foreach ($blocks as $block) {
        $merged = mergeOldNew($block['old'], $block['new']);

        // Skip totally empty blocks (no login id, no data at all)
        if (!arrayHasAnyValue($merged)) continue;

        $records[] = [
            'old'     => $block['old'],
            'updated' => $merged,
        ];
    }

    return $records;
}

/* ============================================================
   Merge new values onto old values. New wins when non-empty,
   otherwise the old value is retained. This produces the final
   record that will actually be written to the database.
   ============================================================ */
function mergeOldNew($old, $new) {
    $merged = $old;
    foreach ($new as $k => $v) {
        if ($v !== '') $merged[$k] = $v;
    }
    return $merged;
}

/* ============================================================
   Remove blocks that are exact duplicates of an earlier block.
   ============================================================ */
function dedupeBlocks($blocks) {
    $seen   = [];
    $result = [];

    foreach ($blocks as $block) {
        $signature = json_encode($block['old']) . '|' . json_encode($block['new']);

        if (isset($seen[$signature])) continue;

        $seen[$signature] = true;
        $result[] = $block;
    }

    return $result;
}

/* ============================================================
   Unified user structure — no old/new prefix on fields
   ============================================================ */
function initUser() {
    return [
        'login_id'    => '',
        'urja_no'     => '',
        'full_name'   => '',
        'section'     => '',
        'designation' => '',
        'phone'       => '',
        'email'       => '',
        'dob'         => '',
    ];
}

function arrayHasAnyValue($user) {
    foreach ($user as $v) {
        if ($v !== '') return true;
    }
    return false;
}

/* ============================================================
   Map a label+value onto a unified user struct
   ============================================================ */
function mapFieldOnto(&$user, $labelLow, $value) {
    $norm = $labelLow;
    $norm = preg_replace('/^(old|new)\s+user\s+/', '', $norm);
    $norm = preg_replace('/^(old|new)\s+/', '', $norm);
    $norm = trim($norm);

    $map = [
        'urja_no'     => ['e-urja no', 'eurja no', 'urja no', 'e urja no'],
        'full_name'   => ['full name'],
        'section'     => ['section'],
        'designation' => ['designation'],
        'phone'       => ['phone no', 'phone', 'mobile'],
        'email'       => ['e-mail address', 'e-mail', 'email address', 'email', 'official mail'],
        'dob'         => ['date of birth', 'dob', 'birth'],
    ];

    foreach ($map as $fieldKey => $keywords) {
        if ($user[$fieldKey] !== '') continue;
        foreach ($keywords as $kw) {
            if (strpos($norm, $kw) !== false) {
                $user[$fieldKey] = $value;
                return;
            }
        }
    }
}

/* ============================================================
   DOCX extraction
   ============================================================ */
function extractDocxTablePairs($filePath) {
    $pairs = [];
    try {
        $phpWord = \PhpOffice\PhpWord\IOFactory::load($filePath);
        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                if ($element instanceof \PhpOffice\PhpWord\Element\Table) {
                    foreach ($element->getRows() as $row) {
                        $cells = $row->getCells();
                        if (count($cells) >= 2) {
                            $label = trim(getCellText($cells[0]));
                            $value = trim(getCellText($cells[1]));
                            if ($label !== '') {
                                $pairs[] = ['label' => $label, 'value' => $value];
                            }
                        } elseif (count($cells) === 1) {
                            $label = trim(getCellText($cells[0]));
                            if ($label !== '') {
                                $pairs[] = ['label' => $label, 'value' => ''];
                            }
                        }
                    }
                }
                if (method_exists($element, 'getElements')) {
                    foreach ($element->getElements() as $child) {
                        if (method_exists($child, 'getText')) {
                            $line = trim($child->getText());
                            if ($line !== '' && strpos($line, ':') !== false) {
                                list($lbl, $val) = explode(':', $line, 2);
                                $lbl = trim($lbl); $val = trim($val);
                                if ($lbl !== '') $pairs[] = ['label' => $lbl, 'value' => $val];
                            }
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {}

    if (empty($pairs)) $pairs = extractDocxTablePairsFromZip($filePath);
    return $pairs;
}

function getCellText($cell) {
    $text = '';
    foreach ($cell->getElements() as $el) {
        if (method_exists($el, 'getElements')) {
            foreach ($el->getElements() as $child) {
                if (method_exists($child, 'getText')) $text .= $child->getText() . ' ';
            }
        } elseif (method_exists($el, 'getText')) {
            $text .= $el->getText() . ' ';
        }
    }
    return trim($text);
}

function extractDocxTablePairsFromZip($filePath) {
    $pairs = [];
    $zip   = new ZipArchive();
    if ($zip->open($filePath) !== true) return $pairs;
    $xmlContent = $zip->getFromName('word/document.xml');
    $zip->close();
    if (!$xmlContent) return $pairs;

    libxml_use_internal_errors(true);
    $sx  = simplexml_load_string($xmlContent);
    $ns  = $sx ? $sx->getNamespaces(true) : [];
    $wNs = $ns['w'] ?? 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    $dom = new DOMDocument();
    $dom->loadXML($xmlContent, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('w', $wNs);

    $rows = $xpath->query('//w:tr');
    foreach ($rows as $row) {
        $cells = $xpath->query('w:tc', $row);
        if ($cells->length >= 2) {
            $label = trim(extractCellTextFromDom($xpath, $cells->item(0)));
            $value = trim(extractCellTextFromDom($xpath, $cells->item(1)));
            if ($label !== '') $pairs[] = ['label' => $label, 'value' => $value];
        } elseif ($cells->length === 1) {
            $label = trim(extractCellTextFromDom($xpath, $cells->item(0)));
            if ($label !== '') $pairs[] = ['label' => $label, 'value' => ''];
        }
    }

    if (empty($pairs)) {
        $paras = $xpath->query('//w:p');
        foreach ($paras as $para) {
            $text = trim(extractCellTextFromDom($xpath, $para));
            if ($text !== '' && strpos($text, ':') !== false) {
                list($lbl, $val) = explode(':', $text, 2);
                $lbl = trim($lbl); $val = trim($val);
                if ($lbl !== '') $pairs[] = ['label' => $lbl, 'value' => $val];
            }
        }
    }
    return $pairs;
}

function extractCellTextFromDom($xpath, $node) {
    $texts = $xpath->query('.//w:t', $node);
    $result = '';
    foreach ($texts as $t) $result .= $t->nodeValue;
    return $result;
}

/* ============================================================
   PDF extraction
   ============================================================ */
function extractPdfTablePairs($filePath) {
    $pairs    = [];
    $parser   = new \Smalot\PdfParser\Parser();
    $pdf      = $parser->parseFile($filePath);
    $allLines = [];

    foreach ($pdf->getPages() as $page) {
        foreach (preg_split('/\r?\n/', $page->getText()) as $line) {
            $line = trim($line);
            if ($line !== '') $allLines[] = $line;
        }
    }

    foreach ($allLines as $line) {
        if (preg_match('/^(.+?)\s*:\s{2,}(.+)$/', $line, $m)) {
            $pairs[] = ['label' => trim($m[1]), 'value' => trim($m[2])];
            continue;
        }
        if (strpos($line, "\t") !== false) {
            $parts = explode("\t", $line, 2);
            $lbl = trim(rtrim($parts[0], ':'));
            $val = trim($parts[1]);
            if ($lbl !== '') { $pairs[] = ['label' => $lbl, 'value' => $val]; continue; }
        }
        if (strpos($line, ':') !== false) {
            list($lbl, $val) = explode(':', $line, 2);
            $lbl = trim($lbl); $val = trim($val);
            if ($lbl !== '') $pairs[] = ['label' => $lbl, 'value' => $val];
        }
    }

    if (empty($pairs)) {
        $i = 0;
        while ($i < count($allLines) - 1) {
            $line = $allLines[$i];
            if (!preg_match('/\d{5,}/', $line)) {
                $lbl = trim(rtrim($line, ':'));
                $val = trim($allLines[$i + 1]);
                if ($lbl !== '' && !preg_match('/\w+\s*:$/', $val)) {
                    $pairs[] = ['label' => $lbl, 'value' => $val];
                    $i += 2; continue;
                }
            }
            $i++;
        }
    }
    return $pairs;
}
?>