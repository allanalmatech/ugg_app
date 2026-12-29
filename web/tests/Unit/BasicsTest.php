<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BasicsTest extends TestCase
{
    public function testConfigurationValuesSurviveQuoting(): void
    {
        foreach (['plain', 'a"b\\c', 'x#y=z $HOME', '\\', ''] as $value) {
            $this->assertSame($value, parse_env(env_line('KEY', $value))['KEY']);
        }
        $this->expectException(InvalidArgumentException::class);
        env_line('KEY', "a\nAPP_ENV=development");
    }

    public static function passwords(): array
    {
        return [
            ['copper lantern orbit', true], ['short', false], ['aaaaaaaaaaaaaaaa', false], ['Password1234', false],
            ['nakato-likes-tea', false], [null, false], [['array'], false], [str_repeat('abcdefgh', 100), false],
        ];
    }

    #[DataProvider('passwords')]
    public function testPasswordRules(mixed $password, bool $accepted): void
    {
        $this->assertSame($accepted, password_problem($password, 'nakato', 'Test Person') === null);
    }

    public function testTemporaryPasswordsMeetTheRules(): void
    {
        $this->assertNull(password_problem(temporary_password(), 'someone'));
        $this->assertNotSame(temporary_password(), temporary_password());
    }

    public static function sittings(): array
    {
        return [
            'before the time on the day' => ['2027-01-01 14:59:59', '2027-01-01T18:00:00+03:00'],
            'just after it starts' => ['2027-01-01 15:00:01', '2027-02-01T18:00:00+03:00'],
            'UTC is still the previous month' => ['2027-01-31 22:00:00', '2027-02-01T18:00:00+03:00'],
            'end of the year' => ['2026-12-29 11:00:00', '2027-01-01T18:00:00+03:00'],
        ];
    }

    #[DataProvider('sittings')]
    public function testNextUsualSitting(string $utcNow, string $expected): void
    {
        $settings = ['timezone' => 'Africa/Kampala', 'meeting_day' => 1, 'meeting_time' => '18:00:00'];
        $this->assertSame($expected, next_usual_sitting($settings, new DateTimeImmutable($utcNow, new DateTimeZone('UTC')))->format(DATE_ATOM));
    }

    public function testReturnPathStaysOnThisSite(): void
    {
        $this->assertSame('/settings/audit.php?page=2', safe_return_path('/settings/audit.php?page=2'));
        foreach (['//evil.example', '/\\evil.example', 'https://evil.example', "/a\r\nX: y", '/logout.php', null, ['x']] as $bad) {
            $this->assertSame('/dashboard.php', safe_return_path($bad));
        }
    }

    public function testTextRules(): void
    {
        $errors = [];
        $this->assertSame('Grace N.', clean_text(['n' => "  Grace \t N. "], 'n', 'a name', 20, $errors));
        $this->assertSame([], $errors);
        clean_text(['a' => ''], 'a', 'a name', 20, $errors);
        clean_text(['b' => ['x']], 'b', 'a name', 20, $errors);
        clean_text(['c' => "x\u{202E}y"], 'c', 'a name', 20, $errors);
        clean_text(['d' => "\xff"], 'd', 'a name', 20, $errors);
        clean_text(['f' => str_repeat('é', 21)], 'f', 'a name', 20, $errors);
        $this->assertSame(['a', 'b', 'c', 'd', 'f'], array_keys($errors));
        $this->assertNull(valid_date('2026-02-30'));
        $this->assertSame('2028-02-29', valid_date('2028-02-29'));
    }

    public function testOutputIsEscaped(): void
    {
        $this->assertStringNotContainsString('<script>', field('x', '<script>', '"><script>', ['x' => '<script>']));
    }

    public function testMigrationSplitterKeepsWholeStatements(): void
    {
        $this->assertSame(["A 'x;y'", "B\nC"], split_sql("A 'x;y';\n\nB\nC;\n"));
    }
}
