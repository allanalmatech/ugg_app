<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** The reusable view components: escaping, accessible names, and icons that exist. */
final class ComponentsTest extends TestCase
{
    private const NASTY = '"><script>alert(1)</script>';

    public function testComponentsEscapeText(): void
    {
        $x = self::NASTY;
        $html = badge($x, $x) . button($x, '', '', ['value' => $x]) . link_button($x, "/a?b=$x") . card($x, '') . empty_state($x, $x) . stat_card($x, $x, $x, '', $x) . details_list([$x => ''])
            . data_table([$x, [$x, $x, $x, 'ascending']], [['', '']], ['caption' => $x, 'class' => $x]) . select_field('n', $x, [$x => $x], $x) . filter_field('n', $x, $x) . filter_bar('', true, $x, $x)
            . disclosure($x, '') . checklist([['label' => $x, 'done' => true, 'detail' => $x]]) . pagination(2, 3, ['q' => $x]) . icon('check', $x) . '<form' . attributes(confirm_attributes($x, $x, $x)) . '></form>';
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testTableNamesEveryCell(): void
    {
        $html = data_table(['Member', ['Amount', 'number'], ['Date', 'nowrap', '?sort=-date', 'ascending']], [['Ann', '500', ''], ['Ben', '20', 'May']], ['total' => ['Total', '520', '']]);
        $this->assertSame(2, substr_count($html, '<th role="rowheader" scope="row"'));
        $this->assertStringContainsString('<td role="cell" class="number" data-label="Amount"><span>500</span></td>', $html);
        $this->assertStringContainsString('class="nowrap blank" data-label="Date"', $html, 'An empty cell can be left out of a card.');
        $this->assertStringContainsString('aria-sort="ascending"', $html);
        $this->assertSame(1, substr_count($html, '<tr role="row" class="total">'));
        $this->assertStringNotContainsString('<table', data_table(['Member'], []));
    }

    public function testIconsAreHiddenOrNamed(): void
    {
        $this->assertStringContainsString('aria-hidden="true"', icon('check'));
        $this->assertStringContainsString('role="img" aria-label="Notices"', icon('bell', 'Notices'));
    }

    /** Newer PHP versions warn about null as an array key, and the app treats a warning in its own code as an error. */
    public function testEmptyChoiceIsShownAsNothing(): void
    {
        $field = ['name' => 'kind', 'type' => 'select', 'options' => ['a' => 'First']];
        $this->assertSame('', show_field($field, null));
        $this->assertSame('First', show_field($field, 'a'));
    }

    /** The security policy blocks styles and scripts written into a page, so none may be used. */
    public function testNoInlineStyleOrScript(): void
    {
        $web = dirname(__DIR__, 2);
        foreach ([...glob("$web/app/includes/*.php"), ...glob("$web/public/*.php"), ...glob("$web/public/*/*.php")] as $file) {
            $text = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/\sstyle=\\\\?"|\son(click|submit|change)=|<script>/', $text, $file);
        }
    }

    /** No emoji or symbol characters stand in for icons. */
    public function testNoSymbolCharactersAsIcons(): void
    {
        $web = dirname(__DIR__, 2);
        foreach ([...glob("$web/app/includes/*.php"), ...glob("$web/public/*.php"), ...glob("$web/public/*/*.php"), "$web/public/assets/js/app.js"] as $file) {
            $this->assertDoesNotMatchRegularExpression('/[\x{2190}-\x{21FF}\x{2300}-\x{27BF}\x{2B00}-\x{2BFF}\x{1F000}-\x{1FAFF}]/u', (string) file_get_contents($file), $file);
        }
    }
}
