<?php
declare(strict_types=1);

final class DocumentsTest extends DatabaseTestCase
{
    private function file(string $name, string $content): array
    {
        $path = tempnam(UGG_STORAGE . '/temp', 'up');
        file_put_contents($path, $content);
        return [$path, $name];
    }

    private function picture(string $text, string $kind = 'png'): string
    {
        $image = imagecreatetruecolor(1240, 700);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $fonts = [...glob('/usr/share/fonts/truetype/*/*Sans-Regular.ttf') ?: [], ...glob('/usr/share/fonts/truetype/*/*.ttf') ?: []];
        foreach (explode("\n", $text) as $i => $line) {
            imagettftext($image, 30, 0, 60, 120 + 70 * $i, imagecolorallocate($image, 0, 0, 0), $fonts[0], $line);
        }
        ob_start();
        $kind === 'png' ? imagepng($image) : imagejpeg($image, null, 92);
        return ob_get_clean();
    }

    private function docx(array $parts): string
    {
        $path = tempnam(UGG_STORAGE . '/temp', 'dx');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return file_get_contents($path);
    }

    private const WORD = ['[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Fictional minutes in Word</w:t></w:r></w:p></w:body></w:document>'];

    private function store(array $files, array $more = [], ?array $actor = null): string
    {
        return store_document($actor ?? $this->officers()['s'], null, $more + ['title' => 'Test paper', 'category' => 'minutes', 'visibility' => 'officers'], $files);
    }

    public function testUnsafeFilesAreRefused(): void
    {
        $bad = [
            'renamed program' => $this->file('photo.png', "MZ\x90\0" . str_repeat("\0", 500)), 'script' => $this->file('shell.php', '<?php echo 1;'), 'page as text picture' => $this->file('a.jpg', '<html><script>alert(1)</script>'),
            'empty' => $this->file('empty.pdf', ''), 'not a pdf' => $this->file('x.pdf', 'hello there'), 'macro' => $this->file('m.docx', $this->docx(self::WORD + ['word/vbaProject.bin' => 'x'])),
            'path escape' => $this->file('p.docx', $this->docx(self::WORD + ['../../evil.txt' => 'x'])), 'zip bomb' => $this->file('b.docx', $this->docx(self::WORD + ['word/media/x.bin' => str_repeat("\0", 30_000_000)])),
            'ordinary zip' => $this->file('z.docx', $this->docx(['a.txt' => 'x'])), 'svg' => $this->file('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ];
        foreach ($bad as $what => $file) {
            try {
                $this->store([$file]);
                $this->fail("$what was accepted");
            } catch (ValidationError $e) {
                $this->assertArrayHasKey('files', $e->fields, $what);
            }
        }
        $this->assertAppError('TOO_LARGE', fn () => $this->store([$this->file('big.txt', str_repeat('a', MAX_FILE_BYTES + 1))]));
        $this->assertSame([], glob(UGG_STORAGE . '/private/documents/*/*'));
        // A hostile name cannot choose where the file goes.
        $id = $this->store([$this->file("../../../etc/pass\0wd<b>.txt", 'Harmless ' . uuid())]);
        $f = row('SELECT * FROM document_files');
        $this->assertDoesNotMatchRegularExpression('#[/<>\0]#', $f['original_filename']);
        $this->assertSame($f['sha256'], hash_file('sha256', document_path($f['storage_key'])));
        $this->assertNotEmpty($id);
    }

    public function testSameFileIsStoredOnce(): void
    {
        array_map('unlink', glob(UGG_STORAGE . '/private/documents/*/*'));
        $file = $this->file('slip.txt', 'Fictional slip');
        $id = $this->store([$file], ['idempotency_key' => 'capture-1']);
        $this->assertSame($id, $this->store([$file], ['idempotency_key' => 'capture-1']), 'A retry returns the first document.');
        $this->assertAppError('DUPLICATE_FILE', fn () => $this->store([$file], ['title' => 'Other name']));
        store_document($this->officers()['s'], $id, [], [$this->file('better.txt', 'Clearer copy')]);
        $versions = present_document($this->officers()['s'], load_document($this->officers()['s'], $id))['versions'];
        $this->assertSame([2, 1], array_column($versions, 'version'));
        $this->assertSame(2, count(glob(UGG_STORAGE . '/private/documents/*/*')));
        array_map('unlink', glob(UGG_STORAGE . '/private/documents/*/*'));
    }

    public function testWhoSeesWhichDocument(): void
    {
        ['s' => $s, 't' => $t, 'c' => $c] = $this->officers();
        [$a, $b] = $this->members(2);
        foreach ([['one', $a], ['two', $b]] as [$login, $m]) {
            $p = $this->person($login, ['member']);
            q('UPDATE users SET member_id = (SELECT id FROM members WHERE public_id = ?) WHERE id = ?', [$m, $p['id']]);
            $people[$login] = $this->reload($p['public_id']);
        }
        $admin = $this->person('admin', ['system_admin']);
        $n = 0;
        foreach (['officers', 'finance', 'member', 'members'] as $v) {
            $ids[$v] = $this->store([$this->file("$v.txt", "Paper $v")], ['visibility' => $v, 'member_id' => $v === 'member' ? $a : ''], $v === 'members' ? $c : $t);
        }
        $sees = function (array $actor) use ($ids): string {
            return implode(',', array_keys(array_filter($ids, function ($id) use ($actor) {
                try {
                    return (bool) load_document($actor, $id);
                } catch (AppError) {
                    return false;
                }
            })));
        };
        $this->assertSame(['officers,finance,member,members', 'officers,members', 'member,members', 'members', ''], [$sees($t), $sees($s), $sees($people['one']), $sees($people['two']), $sees($admin)]);
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->store([$this->file('x.txt', 'Secretary filing')], ['visibility' => 'finance']));
        // Only someone who may publish can show a document to every member, or change what they see.
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->store([$this->file('z.txt', 'For everyone')], ['visibility' => 'members'], $s));
        $this->assertAppError('VALIDATION_ERROR', fn () => update_document($s, $ids['officers'], ['row_version' => 1, 'visibility' => 'members']));
        $this->assertAppError('FORBIDDEN', fn () => store_document($s, $ids['members'], [], [[$this->file('v2.txt', 'New version')[0], 'v2.txt']]));
        $this->assertSame(1, count(list_documents($people['two'], [], 1)['items']));
        $this->assertAppError('FORBIDDEN', fn () => $this->store([$this->file('y.txt', 'Member filing')], [], $people['one']));
    }

    public function testReadingAndCheckingText(): void
    {
        ['s' => $s, 'c' => $c] = $this->officers();
        $pages = $this->store([$this->file('page1.png', $this->picture("Fictional treasury page\nCollected 180000")), $this->file('page2.jpg', $this->picture("Second page\nThank you", 'jpeg'))]);
        $word = $this->store([$this->file('minutes.docx', $this->docx(self::WORD))]);
        $blank = $this->store([$this->file('blank.png', $this->picture(''))]);
        $damaged = $this->store([$this->file('damaged.pdf', "%PDF-1.4\nnot really")]);
        while (run_ocr_job()) {
        }
        $state = fn ($id) => transcription_state($s, $id);
        $this->assertSame('needs_review', $state($pages)['job']['state']);
        $this->assertCount(2, $state($pages)['pages']);
        $this->assertStringContainsStringIgnoringCase('180000', $state($pages)['pages'][0]['raw_text']);
        $this->assertGreaterThan(50, (float) $state($pages)['pages'][0]['confidence']);
        $this->assertStringContainsString('Fictional minutes in Word', $state($word)['pages'][0]['raw_text']);
        $this->assertSame(['failed', 'no_text'], [$state($blank)['job']['state'], $state($blank)['job']['error_code']]);
        $this->assertSame(['failed', 'damaged'], [$state($damaged)['job']['state'], $state($damaged)['job']['error_code']]);
        // Reading never makes a record, and unchecked text is not searchable.
        $this->assertSame([0, 0, 0], [(int) scalar('SELECT COUNT(*) FROM receipts'), (int) scalar('SELECT COUNT(*) FROM minutes'), (int) scalar('SELECT COUNT(*) FROM journal_entries')]);
        $this->assertSame([], search_everything($c, 'Kireka hill'));
        save_transcription($s, $pages, 'Checked by hand: Kireka hill', true, 0);
        $this->assertCount(1, search_everything($c, 'Kireka hill'));
        $this->assertAppError('CONFLICT', fn () => save_transcription($s, $pages, 'Overwrites', true, 0));
        $this->assertAppError('FORBIDDEN', fn () => save_transcription($c, $pages, 'No', true, 1));
        $this->assertStringContainsStringIgnoringCase('180000', $state($pages)['pages'][0]['raw_text'], 'The first reading is kept.');
        $this->assertFileExists(preview_path((int) $state($pages)['version']['id'], 1));
        save_transcription($s, $damaged, 'Typed from the paper', true, 0);
        $this->assertSame('reviewed', $state($damaged)['job']['state']);
        array_map('unlink', glob(UGG_STORAGE . '/private/documents/*/*'));
    }
}
