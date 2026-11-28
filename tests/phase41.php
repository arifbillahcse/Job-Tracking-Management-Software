<?php

declare(strict_types=1);

/**
 * Company logo upload (v1.23.0): the logo is uploaded in Settings, kept in storage/branding, shown on statements and invoices,
 * and only a real PNG or JPEG is accepted. Included by tests/run.php (after phase40.php).
 */

use App\Services\CompanyLogo;
use App\Services\CompanyProfile;

section('Company logo: upload, show, replace, remove');
fresh_db();
fresh_session();
$admin = make_user('Admin', 'p41-admin@example.com');
sign_in($admin);
$dir = CompanyLogo::directory();
$had = CompanyLogo::path();
CompanyLogo::remove();

$tmp = sys_get_temp_dir() . '/p41-' . bin2hex(random_bytes(4));
$png = $tmp . '.png';
$im = imagecreatetruecolor(120, 60);
imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30));
imagepng($im, $png);
$jpg = $tmp . '.jpg';
imagejpeg($im, $jpg);
$svg = $tmp . '.svg';
file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><script>alert(1)</script></svg>');
$fake = $tmp . '-fake.png';
file_put_contents($fake, "<?php echo 'x';");
$tiny = $tmp . '-tiny.png';
$t = imagecreatetruecolor(4, 4);
imagepng($t, $tiny);
$file = static fn (string $path, string $name): array => ['logo' => ['name' => $name, 'tmp_name' => $path, 'size' => (int) filesize($path), 'error' => UPLOAD_ERR_OK, 'type' => '']];

check(CompanyProfile::logoUrl() === '' || str_contains(CompanyProfile::logoUrl(), 'company-logo.png'), 'with nothing uploaded there is no uploaded logo');
call('GET', '/settings');
$r = call('POST', '/settings/logo', [], [], $file($png, 'logo.png'));
check($r->status() === 302 && CompanyLogo::path() !== null, 'a PNG is saved');
$url = CompanyProfile::logoUrl();
check(str_contains($url, '/company-logo?v='), 'the statement and invoice use the uploaded logo');
$served = call('GET', '/company-logo');
check($served->status() === 200 && $served->getHeader('Content-Type') === 'image/png' && $served->getHeader('X-Content-Type-Options') === 'nosniff' && str_starts_with($served->body(), "\x89PNG"), 'it is served as a PNG with nosniff');
check(str_contains(call('GET', '/jobs/statement', [], ['go' => '1', 'driver' => 'Dan'])->body(), 'class="jt-stmt-logo" src="/company-logo?v='), 'the statement header shows it');
check(str_contains(call('GET', '/settings')->body(), 'Remove logo'), 'Settings shows it and a Remove button');

call('GET', '/settings');
call('POST', '/settings/logo', [], [], $file($jpg, 'logo.jpg'));
check(CompanyLogo::path() !== null && count(glob($dir . '/logo.*')) === 1, 'a JPG replaces it, leaving one logo file');

foreach ([[$svg, 'logo.svg', 'an SVG'], [$fake, 'logo.png', 'a file that only has a .png name'], [$tiny, 'tiny.png', 'a 4 x 4 picture']] as [$path, $name, $label]) {
    $before = (string) @filemtime((string) CompanyLogo::path());
    call('GET', '/settings');
    call('POST', '/settings/logo', [], [], $file($path, $name));
    check(CompanyLogo::path() !== null && (string) @filemtime((string) CompanyLogo::path()) === $before && str_contains(call('GET', '/settings')->body(), 'Remove logo'), 'refused: ' . $label);
}
$big = $tmp . '-big.png';
file_put_contents($big, str_repeat('0', CompanyLogo::MAX_BYTES + 10));
call('GET', '/settings');
call('POST', '/settings/logo', [], [], $file($big, 'big.png'));
check(str_contains(call('GET', '/settings')->body(), 'Remove logo') && (int) filesize((string) CompanyLogo::path()) < CompanyLogo::MAX_BYTES, 'refused: a file over 1 MB');
call('GET', '/settings');
$none = call('POST', '/settings/logo');
check($none->status() === 302, 'no file chosen: back to Settings with a message');

check((int) \App\Core\Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'logo_updated'") === 2, 'each saved logo is audited');

section('Company logo: who may change it');
$staff = make_user('Staff', 'p41-staff@example.com');
sign_in($staff);
$beforeStaff = (string) @filemtime((string) CompanyLogo::path());
check(call('POST', '/settings/logo', [], [], $file($png, 'logo.png'))->status() === 403, 'Staff cannot upload');
check(call('POST', '/settings/logo/remove')->status() === 403 && CompanyLogo::path() !== null, 'Staff cannot remove');
check(call('GET', '/company-logo')->status() === 200, 'but any signed-in user can see it on a printout');
$beforeRoute = (string) @filemtime((string) CompanyLogo::path());
check($beforeStaff === $beforeRoute, 'the file did not change');

section('Company logo: remove');
sign_in($admin);
call('GET', '/settings');
call('POST', '/settings/logo/remove');
check(CompanyLogo::path() === null && call('GET', '/company-logo')->status() === 404, 'removed: nothing is served any more');
check((int) \App\Core\Database::fetchValue("SELECT COUNT(*) FROM audit_logs WHERE action = 'logo_removed'") === 1, 'removing is audited');

foreach ([$png, $jpg, $svg, $fake, $tiny, $big] as $f) {
    @unlink($f);
}
unset($had);
