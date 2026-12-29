<?php
declare(strict_types=1);

const OCR_LABELS = ['queued' => 'Waiting to be read', 'processing' => 'Being read', 'needs_review' => 'Text needs checking', 'reviewed' => 'Text checked', 'failed' => 'Could not be read'];
const OCR_ERRORS = ['engine_missing' => 'The text reader is not installed on the server.', 'too_many_pages' => 'The document has too many pages.', 'damaged' => 'The file is damaged or protected by a password.', 'timeout' => 'Reading took too long.', 'no_text' => 'No text was found.', 'error' => 'Reading failed.'];

final class OcrFailure extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly bool $retry = false)
    {
        parent::__construct($reason);
    }
}

/**
 * Runs an outside program without a shell, with limits on time, memory and file size.
 * @return array{0:int,1:string} exit code and output
 */
function run_limited(array $command, int $seconds, int $maxOutput = 5_000_000): array
{
    $limits = ['timeout', '--kill-after=5', (string) $seconds, 'prlimit', '--as=2147483648', '--cpu=' . $seconds, '--fsize=209715200', '--nofile=128'];
    $process = proc_open([...$limits, ...$command], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes, UGG_STORAGE . '/temp', ['PATH' => '/usr/local/bin:/usr/bin:/bin', 'LC_ALL' => 'C.UTF-8', 'OMP_THREAD_LIMIT' => '1']);
    if (!is_resource($process)) {
        return [127, ''];
    }
    $output = (string) stream_get_contents($pipes[1], $maxOutput);
    fclose($pipes[1]);
    return [proc_close($process), $output];
}

function preview_path(int $versionId, int $page): string
{
    return UGG_STORAGE . "/private/previews/$versionId-$page.jpg";
}

/** Reads one waiting document. Returns false when there is nothing to do. */
function run_ocr_job(): bool
{
    $job = transaction(function () {
        $job = row("SELECT * FROM ocr_jobs WHERE (state = 'queued' AND scheduled_at <= UTC_TIMESTAMP()) OR (state = 'processing' AND locked_until < UTC_TIMESTAMP()) ORDER BY scheduled_at, id LIMIT 1 FOR UPDATE SKIP LOCKED");
        if ($job) {
            q("UPDATE ocr_jobs SET state = 'processing', attempts = attempts + 1, locked_until = UTC_TIMESTAMP() + INTERVAL 30 MINUTE WHERE id = ?", [$job['id']]);
        }
        return $job;
    });
    if (!$job) {
        return false;
    }
    $directory = UGG_STORAGE . '/temp/ocr-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        if ($job['attempts'] >= 3) {
            throw new OcrFailure('error');
        }
        [$engine, $pages] = extract_pages((int) $job['version_id'], $directory);
        if (!array_filter($pages, fn ($p) => $p['text'] !== '')) {
            save_ocr_pages((int) $job['id'], $pages);
            throw new OcrFailure('no_text');
        }
        transaction(function () use ($job, $engine, $pages) {
            save_ocr_pages((int) $job['id'], $pages);
            q("UPDATE ocr_jobs SET state = 'needs_review', engine = ?, error_code = '', locked_until = NULL, finished_at = UTC_TIMESTAMP() WHERE id = ?", [$engine, $job['id']]);
            $d = row('SELECT d.public_id, d.title FROM documents d JOIN document_versions v ON v.document_id = d.id WHERE v.id = ?', [$job['version_id']]);
            notify_holders('documents.review', 0, 'ocr', 'Text is ready to check: ' . $d['title'], 'document', $d['public_id']);
        });
    } catch (Throwable $e) {
        $retry = $e instanceof OcrFailure ? $e->retry : true;
        if (!$e instanceof OcrFailure) {
            log_exception($e);
        }
        $again = $retry && $job['attempts'] < 2;
        q('UPDATE ocr_jobs SET state = ?, error_code = ?, locked_until = NULL, scheduled_at = UTC_TIMESTAMP() + INTERVAL 5 MINUTE, finished_at = UTC_TIMESTAMP() WHERE id = ?', [$again ? 'queued' : 'failed', $e instanceof OcrFailure ? $e->reason : 'error', $job['id']]);
    } finally {
        array_map('unlink', glob("$directory/*") ?: []);
        rmdir($directory);
    }
    return true;
}

function save_ocr_pages(int $jobId, array $pages): void
{
    q('DELETE FROM ocr_pages WHERE job_id = ?', [$jobId]);
    foreach ($pages as $i => $p) {
        q('INSERT INTO ocr_pages (job_id, page_number, raw_text, confidence, page_status) VALUES (?, ?, ?, ?, ?)', [$jobId, $i + 1, $p['text'], $p['confidence'] === null ? null : number_format($p['confidence'], 2, '.', ''), $p['status']]);
    }
}

/** @return array{0:string,1:list<array{text:string,confidence:?float,status:string}>} */
function extract_pages(int $versionId, string $directory): array
{
    $files = rows('SELECT * FROM document_files WHERE version_id = ? ORDER BY page_order', [$versionId]);
    $pages = [];
    $engine = '';
    foreach ($files as $i => $file) {
        $path = document_path($file['storage_key']);
        if ($file['mime_type'] === 'text/plain') {
            [$engine, $pages[]] = ['plain text', page_result(file_get_contents($path), null)];
        } elseif ($file['mime_type'] === STORED_MIME['docx']) {
            [$engine, $pages[]] = ['Word document', page_result(docx_text($path), null)];
        } elseif ($file['mime_type'] === 'application/pdf') {
            [$code, $info] = run_limited(['pdfinfo', $path], 30);
            if ($code === 127) {
                throw new OcrFailure('engine_missing');
            }
            if ($code !== 0 || !preg_match('/^Pages:\s+(\d+)/m', $info, $m) || $m[1] < 1) {
                throw new OcrFailure('damaged');
            }
            if ($m[1] > MAX_PAGES) {
                throw new OcrFailure('too_many_pages');
            }
            $engine = 'pdftotext';
            for ($n = 1; $n <= (int) $m[1]; $n++) {
                render_pdf_page($path, $n, 90, "$directory/preview");
                keep_preview("$directory/preview.jpg", $versionId, $n);
                [, $text] = run_limited(['pdftotext', '-f', (string) $n, '-l', (string) $n, '-layout', '-enc', 'UTF-8', $path, '-'], 30);
                if (mb_strlen(trim($text)) >= 20) {
                    $pages[] = page_result($text, null);
                    continue;
                }
                // Little or no text means a scanned page, which is read as a picture.
                render_pdf_page($path, $n, 300, "$directory/page");
                [$engine, $pages[]] = read_picture("$directory/page.jpg");
            }
        } else {
            $upright = upright_picture($path, $file['mime_type'], $directory);
            keep_preview($upright, $versionId, $i + 1);
            [$engine, $pages[]] = read_picture($upright);
        }
    }
    return [$engine, $pages];
}

function page_result(string $text, ?float $confidence): array
{
    $text = mb_substr(trim(preg_replace('/[^\P{C}\n\t]+/u', '', mb_convert_encoding($text, 'UTF-8', 'UTF-8')) ?? ''), 0, 1_000_000);
    return ['text' => $text, 'confidence' => $confidence, 'status' => $text === '' || ($confidence !== null && $confidence < 40) ? 'unreadable' : 'read'];
}

function render_pdf_page(string $path, int $page, int $dpi, string $target): void
{
    [$code] = run_limited(['pdftoppm', '-f', (string) $page, '-l', (string) $page, '-r', (string) $dpi, '-scale-to', $dpi > 200 ? '4000' : '1300', '-jpeg', '-singlefile', $path, $target], 60);
    if ($code !== 0) {
        throw new OcrFailure($code === 124 ? 'timeout' : 'damaged');
    }
}

function keep_preview(string $picture, int $versionId, int $page): void
{
    $target = preview_path($versionId, $page);
    if (!is_dir(dirname($target))) {
        @mkdir(dirname($target), 02770, true);
    }
    // Small enough for mobile data, large enough to read. The original can always be downloaded.
    $image = imagecreatefromjpeg($picture) ?: throw new OcrFailure('damaged');
    if (max(imagesx($image), imagesy($image)) > 1600) {
        $image = imagescale($image, (int) round(imagesx($image) * 1600 / max(imagesx($image), imagesy($image))));
    }
    imagejpeg($image, $target, 78);
    chmod($target, 0640);
}

/** Turns the photograph the way the camera noted and limits its size. The original is untouched. */
function upright_picture(string $path, string $mime, string $directory): string
{
    ini_set('memory_limit', '1G');
    $image = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($path), 'image/png' => @imagecreatefrompng($path), default => @imagecreatefromwebp($path),
    };
    if (!$image) {
        throw new OcrFailure('damaged');
    }
    $turn = [3 => 180, 6 => 270, 8 => 90][$mime === 'image/jpeg' ? (@exif_read_data($path)['Orientation'] ?? 1) : 1] ?? 0;
    if ($turn) {
        $image = imagerotate($image, $turn, 0);
    }
    if (max(imagesx($image), imagesy($image)) > 3500) {
        $scale = 3500 / max(imagesx($image), imagesy($image));
        $image = imagescale($image, (int) (imagesx($image) * $scale), (int) (imagesy($image) * $scale));
    }
    $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
    imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
    imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
    imagejpeg($flat, "$directory/upright.jpg", 88);
    return "$directory/upright.jpg";
}

/** @return array{0:string,1:array} engine and page */
function read_picture(string $path): array
{
    [$code, $version] = run_limited(['tesseract', '--version'], 10);
    if ($code !== 0) {
        throw new OcrFailure('engine_missing');
    }
    [$code, $tsv] = run_limited(['tesseract', $path, 'stdout', '-l', config('OCR_LANGUAGE', 'eng'), 'tsv'], 120);
    if ($code !== 0) {
        throw new OcrFailure($code === 124 ? 'timeout' : 'error', true);
    }
    $lines = [];
    $scores = [];
    foreach (explode("\n", $tsv) as $entry) {
        $c = explode("\t", $entry);
        if (count($c) >= 12 && $c[0] === '5' && trim($c[11]) !== '') {
            $lines["$c[2].$c[3].$c[4]"][] = trim($c[11]);
            $scores[] = (float) $c[10];
        }
    }
    return ['tesseract ' . (preg_match('/tesseract v?([\d.]+)/', $version, $m) ? $m[1] : ''), page_result(implode("\n", array_map(fn ($w) => implode(' ', $w), $lines)), $scores ? array_sum($scores) / count($scores) : 0.0)];
}

/** Text of a Word document. Nothing in the file is executed and no outside address is opened. */
function docx_text(string $path): string
{
    if (docx_problem($path) !== null) {
        throw new OcrFailure('damaged');
    }
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::RDONLY);
    $xml = (string) $zip->getFromName('word/document.xml', 50_000_000);
    $zip->close();
    if (stripos($xml, '<!DOCTYPE') !== false) {
        throw new OcrFailure('damaged');
    }
    $reader = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $text = '';
    while (@$reader->read()) {
        if ($reader->nodeType === XMLReader::ELEMENT) {
            $text .= match ($reader->name) {
                'w:t' => $reader->readString(), 'w:tab' => "\t", 'w:br' => "\n", default => '',
            };
        } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
            $text .= match ($reader->name) {
                'w:p' => "\n", 'w:tc' => "\t", default => '',
            };
        }
    }
    return $text;
}

// ---------------------------------------------------------------- review

/** The latest version's raw pages and the current transcription, for the reviewer. */
function transcription_state(array $actor, string $publicId): array
{
    require_permission($actor, 'documents.review');
    $document = load_document($actor, $publicId);
    $version = row('SELECT * FROM document_versions WHERE document_id = ? ORDER BY version DESC LIMIT 1', [$document['id']]);
    $job = row('SELECT * FROM ocr_jobs WHERE version_id = ?', [$version['id']]);
    return ['document' => $document, 'version' => $version, 'job' => $job, 'pages' => rows('SELECT page_number, raw_text, confidence, page_status FROM ocr_pages WHERE job_id = ? ORDER BY page_number', [$job['id']]),
        'files' => rows('SELECT page_order, mime_type FROM document_files WHERE version_id = ? ORDER BY page_order', [$version['id']]),
        'transcription' => row('SELECT t.*, u.name AS editor FROM transcription_versions t JOIN users u ON u.id = t.editor_id WHERE t.version_id = ? ORDER BY t.revision DESC LIMIT 1', [$version['id']]),
        'history' => rows('SELECT t.revision, t.state, t.created_at, u.name AS editor FROM transcription_versions t JOIN users u ON u.id = t.editor_id WHERE t.document_id = ? ORDER BY t.revision DESC', [$document['id']])];
}

/** Saves the reviewer's text as a new revision, as a draft or approved. Raw text and pictures are kept. */
function save_transcription(array $actor, string $publicId, mixed $text, bool $approve, int $baseRevision): void
{
    require_permission($actor, 'documents.review');
    $errors = [];
    $clean = clean_field($actor, ['name' => 'transcription', 'label' => 'The text', 'type' => 'textarea', 'required' => true, 'max' => 1_000_000], $text, null, $errors, 'transcription');
    if ($errors) {
        throw new ValidationError($errors);
    }
    transaction(function () use ($actor, $publicId, $clean, $approve, $baseRevision) {
        lock_ledger();
        $document = load_document($actor, $publicId, true);
        $version = row('SELECT v.id, j.id AS job_id, j.state FROM document_versions v JOIN ocr_jobs j ON j.version_id = v.id WHERE v.document_id = ? ORDER BY v.version DESC LIMIT 1', [$document['id']]);
        if (in_array($version['state'], ['queued', 'processing'], true)) {
            throw new AppError(409, 'CONFLICT', 'This document is still being read. Try again in a few minutes.');
        }
        $latest = (int) scalar('SELECT COALESCE(MAX(revision), 0) FROM transcription_versions WHERE document_id = ?', [$document['id']]);
        if ($latest !== $baseRevision) {
            throw new ConflictError();
        }
        if ($approve) {
            q("UPDATE transcription_versions SET state = 'superseded' WHERE document_id = ? AND state = 'approved'", [$document['id']]);
            q("UPDATE ocr_jobs SET state = 'reviewed' WHERE id = ?", [$version['job_id']]);
        }
        q('INSERT INTO transcription_versions (document_id, version_id, editor_id, approved_by, revision, transcription, state, created_at, approved_at) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)',
            [$document['id'], $version['id'], $actor['id'], $approve ? $actor['id'] : null, $latest + 1, $clean, $approve ? 'approved' : 'draft', $approve ? utc_now() : null]);
        audit($approve ? 'document.text_approved' : 'document.text_edited', 'document', $publicId, ['revision' => $latest + 1], (int) $actor['id']);
    });
}

function retry_ocr(array $actor, string $publicId): void
{
    require_permission($actor, 'documents.review');
    $document = load_document($actor, $publicId);
    q("UPDATE ocr_jobs SET state = 'queued', attempts = 0, error_code = '', scheduled_at = UTC_TIMESTAMP() WHERE state = 'failed' AND version_id = (SELECT id FROM (SELECT id FROM document_versions WHERE document_id = ? ORDER BY version DESC LIMIT 1) x)", [$document['id']]);
    audit('document.read_again', 'document', $publicId, [], (int) $actor['id']);
}
