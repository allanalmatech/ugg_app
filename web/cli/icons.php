<?php
declare(strict_types=1);

// Builds web/public/assets/icons.svg from the "icons" folder of the lucide-static package:
//   npm pack lucide-static && tar xzf lucide-static-*.tgz && php web/cli/icons.php package
// To add an icon, add its Lucide name here, run this again, and use icon('name') in a page.
const ICONS = ['arrow-down', 'arrow-left', 'arrow-up', 'bell', 'calendar-days', 'chart-column', 'check', 'chevron-down', 'chevron-left', 'chevron-right', 'circle-alert', 'circle-check',
    'clock', 'download', 'file-check', 'file-text', 'folder-open', 'hand-coins', 'history', 'inbox', 'info', 'key-round', 'landmark', 'layout-dashboard', 'link', 'list-checks', 'list-filter',
    'log-out', 'menu', 'pencil', 'plus', 'refresh-cw', 'search', 'send', 'settings', 'shield-check', 'sprout', 'undo-2', 'upload', 'user-round', 'users', 'x'];

$source = rtrim($argv[1] ?? '', '/');
if (!is_file("$source/icons/check.svg")) {
    fwrite(STDERR, "Give the unpacked lucide-static folder.\n");
    exit(1);
}
$version = json_decode((string) file_get_contents("$source/package.json"), true)['version'];
$svg = "<!-- Lucide $version, https://lucide.dev, ISC License. See icons-LICENSE.txt. Built by web/cli/icons.php. -->\n"
    . '<svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . "\n";
foreach (ICONS as $name) {
    if (!is_file("$source/icons/$name.svg") || !preg_match('#<svg[^>]*>(.*)</svg>#s', (string) file_get_contents("$source/icons/$name.svg"), $m)) {
        fwrite(STDERR, "No icon called $name.\n");
        exit(1);
    }
    $svg .= "<symbol id=\"$name\" viewBox=\"0 0 24 24\">" . preg_replace('/\s*\n\s*/', '', trim($m[1])) . "</symbol>\n";
}
file_put_contents(__DIR__ . '/../public/assets/icons.svg', $svg . "</svg>\n");
copy("$source/LICENSE", __DIR__ . '/../public/assets/icons-LICENSE.txt');
echo count(ICONS) . " icons written.\n";
