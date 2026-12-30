<?php
declare(strict_types=1);

/** The shell around the pages: the menu follows the person's role and shows where they are. */
final class InterfaceTest extends HttpTestCase
{
    private function page(string $path, string $cookie, int $status = 200): DOMXPath
    {
        $r = $this->send('GET', $path, null, ["Cookie: $cookie"]);
        $this->assertSame($status, $r['status'], $path);
        // An icon that is used but not in the file would be an empty space.
        preg_match_all('/<use href="[^"#]*#([^"]+)"/', $r['body'], $used);
        $this->assertSame([], array_values(array_diff(array_unique($used[1]), $this->icons())), $path);
        $document = new DOMDocument();
        @$document->loadHTML($r['body']);
        return new DOMXPath($document);
    }

    /** @return list<string> */
    private function icons(): array
    {
        preg_match_all('/<symbol id="([^"]+)"/', (string) file_get_contents(__DIR__ . '/../../public/assets/icons.svg'), $m);
        return $m[1];
    }

    private function texts(DOMXPath $page, string $query): array
    {
        return array_map(fn ($n) => trim(preg_replace('/\s+/', ' ', $n->textContent)), iterator_to_array($page->query($query)));
    }

    private const SIDEBAR = '//nav[@class="sidebar"]//a[@class="nav-link"]';

    public function testMenuFollowsTheRole(): void
    {
        $this->officers();
        $this->person('admin', ['system_admin']);
        $this->person('plain', ['member']);
        $expected = [
            'treasurer' => ['Overview', 'Members', 'Meetings', 'Activities', 'Cash rounds', 'Treasury', 'Bank and accounts', 'Documents', 'Reports', 'Settings'],
            'admin' => null, 'plain' => null,
        ];
        foreach ($expected as $login => $menu) {
            [$cookie] = $this->signIn($login);
            $page = $this->page('/dashboard.php', $cookie);
            $links = $this->texts($page, self::SIDEBAR);
            if ($menu) {
                $this->assertSame($menu, $links);
            }
            // Every place offered opens, on each of the three forms of the menu.
            $urls = array_map(fn ($n) => $n->nodeValue, iterator_to_array($this->page('/more.php', $cookie)->query('//nav[@class="menu-page" or @class="bottomnav"]//a/@href')));
            foreach (array_unique($urls) as $url) {
                $this->page($url, $cookie);
            }
            if ($login === 'plain') {
                $this->assertNotContains('Settings', $links);
                $this->assertNotContains('Bank and accounts', $links);
            }
        }
    }

    public function testCurrentPlaceIsMarkedOnceInEachMenu(): void
    {
        $this->officers();
        [$cookie] = $this->signIn('treasurer');
        $page = $this->page('/treasury/expenses.php', $cookie);
        $this->assertSame(['Treasury'], $this->texts($page, '//a[@class="nav-link"][@aria-current="true"]'));
        $this->assertSame(['Expenses'], $this->texts($page, '//div[@class="nav-pages"]//a[@aria-current="page"]'));
        $this->assertSame(['Expenses'], $this->texts($page, '//details[@class="page-picker"]//a[@aria-current="page"]'));
        $this->assertSame(['Treasury'], $this->texts($page, '//nav[@class="bottomnav"]//a[@aria-current]'));
        $this->assertSame(['Expenses'], $this->texts($page, '//h1'));
        // A section that has no place in the bottom bar belongs to Menu there.
        $this->assertSame(['Menu'], $this->texts($this->page('/members/index.php', $cookie), '//nav[@class="bottomnav"]//a[@aria-current]'));
    }

    public function testTemporaryPasswordShowsNoMenu(): void
    {
        $this->person('fresh', ['member']);
        q("UPDATE users SET must_change_password = 1, temp_password_expires_at = '2099-01-01' WHERE login_identifier = 'fresh'");
        [$cookie] = $this->signIn('fresh');
        $page = $this->page('/account/password.php', $cookie);
        $this->assertSame([[], []], [$this->texts($page, self::SIDEBAR), $this->texts($page, '//nav[@class="bottomnav"]')]);
        $this->assertCount(1, $this->texts($page, '//form[@action="/logout.php"]'));
    }

    public function testDecisionsAskFirstAndKeepTheirVersion(): void
    {
        $s = $this->officers()['s'];
        $policy = save_record($s, 'policy', null, ['version_label' => 'Rates "a" <b>', 'effective_from' => '2025-01-01', 'ordinary_amount' => '50000', 'receiver_amount' => '30000', 'nonreceiver_amount' => '10000', 'membership_fee' => '10000', 'late_fine' => '2000', 'basis' => 'Test']);
        $this->act($s, 'policy', $policy, 'submit');
        [$cookie] = $this->signIn('chair');
        $page = $this->page("/meetings/policy.php?id=$policy", $cookie);
        $form = '//form[.//button[@value="approve"]]';
        $this->assertCount(1, $this->texts($page, "{$form}[@data-confirm][.//input[@name='row_version']][.//input[@name='csrf']]"));
        $this->assertStringContainsString('Rates "a" <b>', $page->query("$form/@data-confirm-text")->item(0)->nodeValue);
        [$own] = $this->signIn('secretary');
        $this->assertCount(0, $this->texts($this->page("/meetings/policy.php?id=$policy", $own), $form), 'The preparer is not offered approval.');
    }

    public function testFontIsAllowedAndServedFromHere(): void
    {
        $page = $this->send('GET', '/login.php');
        $this->assertStringContainsString("font-src 'self'", $page['head']);
        $this->assertDoesNotMatchRegularExpression('#(src|href)="(https?:)?//#', $page['body'], 'Nothing is loaded from another site.');
        foreach (['/assets/fonts/figtree-latin.woff2', '/assets/icons.svg', '/assets/css/app.css', '/assets/js/app.js'] as $path) {
            $this->assertSame(200, $this->send('GET', $path)['status'], $path);
        }
    }
}
