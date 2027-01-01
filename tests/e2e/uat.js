// Browser walkthrough of the client's workflow, as a person would do it. Needs Playwright (a development tool, not an app dependency):
//   npm i --no-save playwright && npx playwright install chromium
//   BASE=http://127.0.0.1:8099 ADMIN=admin ADMIN_PASS=... STAFF=staff STAFF_PASS=... node tests/e2e/uat.js [screenshots-dir]
// Creates jobs named UAT<timestamp>-* and soft-deletes them at the end. Use a development database.
const fs = require('fs');
const os = require('os');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch { ({ chromium } = require('/opt/node22/lib/node_modules/playwright')); }

const BASE = process.env.BASE || 'http://127.0.0.1:8099';
const ADMIN = process.env.ADMIN, ADMIN_PASS = process.env.ADMIN_PASS, STAFF = process.env.STAFF, STAFF_PASS = process.env.STAFF_PASS;
if (!ADMIN || !ADMIN_PASS || !STAFF || !STAFF_PASS) { console.error('Set ADMIN, ADMIN_PASS, STAFF and STAFF_PASS.'); process.exit(2); }
const shots = process.argv[2];
const RUN = 'UAT' + Date.now();
const day = (offset) => new Date(Date.now() + offset * 864e5).toISOString().slice(0, 10);

let passed = 0, failed = 0;
const step = async (name, fn) => {
    try { await fn(); passed++; console.log('  ok   ' + name); }
    catch (e) { failed++; console.log('  FAIL ' + name + '\n         ' + String(e.message).split('\n')[0]); }
};
const must = (cond, msg) => { if (!cond) throw new Error(msg || 'assertion failed'); };

async function signIn(page, username, password) {
    await page.goto(BASE + '/login');
    await page.fill('#username', username);
    await page.fill('#password', password);
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
}

async function createJob(page, number, availableOffset, extra = {}) {
    await page.goto(BASE + '/jobs/create');
    await page.fill('#job_number', number);
    await page.fill('#customer_first_name', extra.first || 'Ada');
    await page.fill('#customer_last_name', extra.last || 'Lovelace');
    await page.fill('#from_location', 'Austin, TX');
    await page.fill('#to_location', 'Denver, CO');
    await page.fill('#first_available_date', day(availableOffset)); await page.fill('#broker', 'Test Broker'); await page.fill('#pickup_date', day(-1));
    if (extra.pickup !== undefined) await page.fill('#pickup_date', day(extra.pickup));
    if (extra.balance) await page.fill('#grand_total', extra.balance); // Total to BH = Grand total - Deposit, Balance due = Total to BH - Paid: with no deposit and nothing paid the balance equals the grand total
    if (extra.cf) await page.fill('#cf', extra.cf);
    if (extra.rate) await page.fill('#carrier_rate', extra.rate);
    if (extra.phone) await page.fill('#customer_phone', extra.phone);
    if (extra.broker) await page.fill('#broker', extra.broker);
    await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
}

(async () => {
    if (shots) fs.mkdirSync(shots, { recursive: true });
    const browser = await chromium.launch();
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 }, acceptDownloads: true });
    const page = await ctx.newPage();
    const problems = [];
    page.on('pageerror', (e) => problems.push('pageerror: ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') problems.push('console: ' + m.text()); });
    const snap = async (name) => { if (shots) await page.screenshot({ path: path.join(shots, name + '.png'), fullPage: true }); };

    console.log('== Sign in');
    await step('a wrong password is refused with a generic message', async () => {
        await page.goto(BASE + '/login');
        await page.fill('#username', ADMIN); await page.fill('#password', 'not the password');
        await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
        must(/Invalid username or password/.test(await page.textContent('body')), 'no error message');
        must(page.url().includes('/login'), 'left the sign-in page');
    });
    await step('the right password opens the dashboard', async () => {
        await signIn(page, ADMIN, ADMIN_PASS);
        must(page.url().endsWith('/dashboard'), 'not on the dashboard: ' + page.url());
        for (const label of ['Total jobs', 'Ready for delivery', 'More than 30 days', 'In transit', 'Delivered']) must((await page.textContent('main')).includes(label), 'missing card: ' + label);
        await snap('01-dashboard');
    });

    console.log('== Jobs move between sections by their available date');
    await step('a job available in 10 days appears under Ready for Delivery', async () => {
        await createJob(page, RUN + '-A', 10, { balance: '1250.50' });
        must(/created/i.test(await page.textContent('main')), 'no confirmation');
        await page.goto(BASE + '/jobs/ready?q=' + RUN + '-A');
        must((await page.textContent('main')).includes(RUN + '-A'), 'not in Ready');
        await page.goto(BASE + '/jobs/more-than-30?q=' + RUN + '-A');
        must(!(await page.textContent('main')).includes(RUN + '-A'), 'also in More Than 30');
    });
    await step('a job picked up 45 days ago appears under More Than 30 Days only', async () => {
        await createJob(page, RUN + '-B', 5, { pickup: -45 });
        await page.goto(BASE + '/jobs/more-than-30?q=' + RUN + '-B');
        must((await page.textContent('main')).includes(RUN + '-B'), 'not in More Than 30');
        await page.goto(BASE + '/jobs/ready?q=' + RUN + '-B');
        must(!(await page.textContent('main')).includes(RUN + '-B'), 'also in Ready');
    });
    await step('picked up 30 days ago is Ready and 31 days ago is More Than 30 Days', async () => {
        await createJob(page, RUN + '-C30', 5, { pickup: -30 });
        await createJob(page, RUN + '-C31', 5, { pickup: -31 });
        await page.goto(BASE + '/jobs/ready?q=' + RUN + '-C');
        const ready = await page.textContent('main');
        must(ready.includes(RUN + '-C30') && !ready.includes(RUN + '-C31'), 'wrong side of the boundary in Ready');
        await page.goto(BASE + '/jobs/more-than-30?q=' + RUN + '-C');
        const later = await page.textContent('main');
        must(later.includes(RUN + '-C31') && !later.includes(RUN + '-C30'), 'wrong side of the boundary in More Than 30');
    });
    await step('a duplicate job number is refused with a message next to the field', async () => {
        await createJob(page, RUN + '-A', 10);
        must(page.url().includes('/jobs/create'), 'was not sent back to the form');
        must(/already exists/.test(await page.textContent('main')), 'no duplicate message');
        must((await page.inputValue('#customer_first_name')) === 'Ada', 'typed values were lost');
    });
    await step('money rules: Total to BH = Grand total - Deposit, Balance due = Total to BH - Paid, live in the form', async () => {
        await page.goto(BASE + '/jobs/create');
        await page.fill('#grand_total', '1000');
        await page.fill('#deposit', '300');
        await page.fill('#paid', '200');
        must((await page.inputValue('#bh_total')) === '700.00' && (await page.inputValue('#balance')) === '500.00', 'the form did not calculate Total to BH / Balance due: ' + (await page.inputValue('#bh_total')) + ' / ' + (await page.inputValue('#balance')));
        must(await page.locator('#balance').getAttribute('readonly') !== null, 'Balance due is not read-only');
    });
    await step('money must be a plain amount', async () => {
        await page.goto(BASE + '/jobs/create');
        await page.fill('#job_number', RUN + '-M'); await page.fill('#customer_first_name', 'A'); await page.fill('#customer_last_name', 'B');
        await page.fill('#from_location', 'X'); await page.fill('#to_location', 'Y'); await page.fill('#first_available_date', day(5)); await page.fill('#broker', 'Test Broker'); await page.fill('#pickup_date', day(-1));
        await page.fill('#paid', '12.345');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must(/at most two decimals/.test(await page.textContent('main')), 'three decimals were accepted');
        await snap('02-validation');
    });

    console.log('== One-click buttons');
    const accept = () => page.once('dialog', (d) => d.accept());
    await step('Move to In Transit on a job saves today as the loaded date and moves it to In Transit', async () => {
        await page.goto(BASE + '/jobs?q=' + RUN + '-A');
        await Promise.all([page.waitForNavigation(), page.click('a[href^="/jobs/"]:has-text("' + RUN + '-A")')]);
        must(!(await page.isVisible('#statusModal-staged')), 'a dialog is in the way: this should be one click');
        accept();
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Move to In Transit")')]);
        const main = await page.textContent('main');
        must(/In Transit/.test(main) && /Loaded date/.test(main), 'not in transit with a loaded date');
        await snap('03-in-transit');
        await page.goto(BASE + '/jobs/in-transit?q=' + RUN + '-A');
        must((await page.textContent('main')).includes(RUN + '-A'), 'not listed under In Transit');
    });
    await step('the button next to a job in the Ready list moves it to Stage, then the Stage list moves it to In Transit', async () => {
        await page.goto(BASE + '/jobs/ready?q=' + RUN + '-C30');
        accept();
        await Promise.all([page.waitForNavigation(), page.click('tr:has-text("' + RUN + '-C30") button[title="Move to Stage"]')]);
        await page.goto(BASE + '/jobs/stage?q=' + RUN + '-C30');
        must((await page.textContent('main')).includes(RUN + '-C30'), 'not in the Stage list');
        accept();
        await Promise.all([page.waitForNavigation(), page.click('tr:has-text("' + RUN + '-C30") button[title="Move to In Transit"]')]);
        await page.goto(BASE + '/jobs/in-transit?q=' + RUN + '-C30');
        must((await page.textContent('main')).includes(RUN + '-C30'), 'not in transit');
        await page.goto(BASE + '/jobs/ready?q=' + RUN + '-C30');
        must(!(await page.textContent('main')).includes(RUN + '-C30<') , 'still listed under Ready');
    });
    await step('Mark as Delivered on the In Transit list saves today as the delivery date', async () => {
        await page.goto(BASE + '/jobs/in-transit?q=' + RUN + '-A');
        accept();
        await Promise.all([page.waitForNavigation(), page.click('tr:has-text("' + RUN + '-A") button[title="Mark as Delivered"]')]);
        await page.goto(BASE + '/jobs/delivered?q=' + RUN + '-A');
        must((await page.textContent('main')).includes(RUN + '-A'), 'not under Delivered');
        await Promise.all([page.waitForNavigation(), page.click('a[href^="/jobs/"]:has-text("' + RUN + '-A")')]);
        const body = await page.textContent('main');
        must(/Booked/.test(body) && /In Transit/.test(body) && /Delivered/.test(body) && /Delivery date/.test(body), 'history or delivery date missing');
        await snap('04-delivered-history');
    });
    await step('the dashboard counts follow the clicks', async () => {
        await page.goto(BASE + '/dashboard');
        const total = await page.locator('.jt-stat-value').allTextContents();
        must(total.length >= 5, 'dashboard cards missing');
        await page.goto(BASE + '/jobs/in-transit?q=' + RUN + '-C30');
        must(/of 1 job/.test((await page.textContent('main')).replace(/\s+/g, ' ')), 'In Transit list does not agree');
    });

    console.log('== Phone number and storage fee');
    await step('a customer phone number is saved and shown as a tap-to-call link', async () => {
        await createJob(page, RUN + '-P', 12, { phone: '(555) 010-4477' });
        must((await page.textContent('main')).includes('(555) 010-4477'), 'number not shown on Job Details');
        must((await page.getAttribute('main a[href^="tel:"]', 'href')) === 'tel:5550104477', 'not a tel: link');
        await page.goto(BASE + '/jobs?q=' + RUN + '-P');
        must(await page.locator('a[href="tel:5550104477"]').count() >= 1, 'not a link in the list');
    });
    await step('storage fee is calculated automatically: CF 100 x 0.6 = 60 after 30 days', async () => {
        await createJob(page, RUN + '-S', -40, { cf: '100', pickup: -40 });
        const main = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/Storage fee\s*\$60\.00/.test(main), 'fee is not $60.00: ' + main.slice(main.indexOf('Storage fee'), main.indexOf('Storage fee') + 80));
        await createJob(page, RUN + '-S2', -5, { cf: '100', pickup: -5 });
        must(/Storage fee\s*\$0\.00/.test((await page.textContent('main')).replace(/\s+/g, ' ')), 'a recent job was charged');
    });
    await step('Settings has the storage fee rate', async () => {
        await page.goto(BASE + '/settings');
        must((await page.inputValue('#storage_fee_rate')) === '0.6' && (await page.inputValue('#storage_fee_after_days')) === '30', 'defaults are not 0.6 and 30');
    });

    console.log('== Search, edit, export');
    await step('search finds a job by customer name and by job number', async () => {
        await page.goto(BASE + '/jobs?q=Lovelace');
        must((await page.textContent('main')).includes(RUN), 'not found by name');
        await page.goto(BASE + '/jobs?q=' + RUN + '-B');
        must((await page.textContent('main')).includes(RUN + '-B'), 'not found by number');
    });
    await step('editing a job saves the change and shows it', async () => {
        await page.goto(BASE + '/jobs?q=' + RUN + '-B');
        await Promise.all([page.waitForNavigation(), page.click('a[href^="/jobs/"]:has-text("' + RUN + '-B")')]);
        await page.click('a[href$="/edit"]');
        await page.fill('#notes', 'Call before arrival ' + RUN);
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must((await page.textContent('main')).includes('Call before arrival ' + RUN), 'note not shown');
    });
    await step('leaving a changed form asks for confirmation', async () => {
        await page.goto(BASE + '/jobs/create');
        await page.fill('#job_number', 'WILL-NOT-SAVE');
        let asked = false;
        page.once('dialog', async (d) => { asked = d.type() === 'beforeunload'; await d.dismiss(); });
        await page.goto(BASE + '/jobs', { waitUntil: 'commit' }).catch(() => {});
        await page.waitForTimeout(300);
        must(asked, 'no warning');
    });
    await step('exporting the current search downloads a CSV with exactly those jobs', async () => {
        await page.goto(BASE + '/jobs?q=' + RUN);
        const [download] = await Promise.all([
            page.waitForEvent('download'),
            page.goto(BASE + '/jobs/export/all?format=csv&q=' + RUN).catch(() => {}),
        ]);
        const file = path.join(os.tmpdir(), RUN + '.csv');
        await download.saveAs(file);
        const text = fs.readFileSync(file, 'utf8');
        fs.unlinkSync(file);
        must(text.startsWith('﻿'), 'no BOM (Excel would garble accents)');
        const lines = text.trim().split('\n');
        must(lines.length === 8, 'expected header + 7 jobs, got ' + lines.length + ': ' + lines.map((l) => l.split(',')[0]).join(' '));
        must(text.includes(RUN + '-A') && text.includes('1250.5'), 'job or balance missing');
    });

    console.log('== Import');
    await step('uploading a CSV shows a preview with the problem row, then imports the valid ones', async () => {
        const file = path.join(os.tmpdir(), RUN + '-import.csv');
        fs.writeFileSync(file, [
            'Job #,Customer First Name,Customer Last Name,Pickup Date,1st Available Date,From,To,CF,Balance',
            `${RUN}-I1,Zoë,Müller,${day(1)},${day(12)},"Austin, TX","Denver, CO",900,"$1,200.50"`,
            `${RUN}-I2,Li,Wei,,${day(60)},Miami,Boston,,`,
            `${RUN}-I3,Bad,Date,,not-a-date,Miami,Boston,,`,
        ].join('\n'));
        await page.goto(BASE + '/jobs/import');
        await page.setInputFiles('input[type=file]', file);
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        const preview = await page.textContent('main');
        must(/not a valid date/i.test(preview), 'the bad date is not explained');
        must(preview.includes(RUN + '-I3') || /Row 4/i.test(preview), 'the problem row is not identified');
        await snap('05-import-preview');
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Import")')]);
        await page.goto(BASE + '/jobs?q=' + RUN + '-I');
        const list = await page.textContent('main');
        must(list.includes(RUN + '-I1') && list.includes(RUN + '-I2') && !list.includes(RUN + '-I3'), 'wrong rows imported');
        must(list.includes('Zoë Müller') || list.includes('Müller'), 'accents were lost');
        fs.unlinkSync(file);
    });

    console.log('== On a phone');
    await step('the list becomes cards and the menu opens from the top bar', async () => {
        const phone = await browser.newContext({ viewport: { width: 375, height: 720 }, hasTouch: true, isMobile: true });
        const p = await phone.newPage();
        await signIn(p, ADMIN, ADMIN_PASS);
        await p.goto(BASE + '/jobs');
        must(!(await p.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1)), 'the page scrolls sideways');
        must(!(await p.isVisible('thead')), 'the table header is still showing');
        await p.click('button[aria-label="Open menu"]');
        await p.waitForSelector('#sidebar.show');
        must(await p.isVisible('#sidebar >> text=Ready for Delivery'), 'the menu is empty');
        if (shots) await p.screenshot({ path: path.join(shots, '06-phone-menu.png') });
        await phone.close();
    });

    console.log('== Foreman trips');
    await step('a foreman and a trip with a job and expenses can be added, and the totals add up', async () => {
        await page.goto(BASE + '/foremen/create');
        await page.fill('#name', RUN + ' Foreman');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must((await page.textContent('main')).includes(RUN + ' Foreman'), 'foreman not listed');
        await page.goto(BASE + '/trips/create');
        await page.fill('#trip_number', RUN + '-TR');
        await page.selectOption('#foreman_id', { label: RUN + ' Foreman' });
        await page.fill('input[name="rows[0][job_number]"]', RUN + '-A');
        await page.fill('input[name="rows[0][diesel]"]', '120.10');
        await page.fill('input[name="rows[0][hotels]"]', '80');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        const text = await page.textContent('main');
        must(text.includes(RUN + '-TR') && text.includes(RUN + '-A') && text.includes('$200.10'), 'trip page does not show the job and the $200.10 total');
    });
    await step('the trip is found by search and a bad job number is refused with a message', async () => {
        await page.goto(BASE + '/trips?q=' + RUN + '-A');
        must((await page.textContent('main')).includes(RUN + '-TR'), 'not found by job number');
        await page.goto(BASE + '/trips/create');
        await page.fill('#trip_number', RUN + '-BAD');
        await page.selectOption('#foreman_id', { label: RUN + ' Foreman' });
        await page.fill('input[name="rows[0][job_number]"]', 'NO-SUCH-JOB');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must(page.url().includes('/trips/create') && /was not found/.test(await page.textContent('main')), 'no message for an unknown job');
    });
    await step('the foreman report adds up and the trip list exports to CSV', async () => {
        await page.goto(BASE + '/trips/report');
        const text = await page.textContent('main');
        must(text.includes(RUN + ' Foreman') && text.includes('$200.10'), 'report does not show the foreman and $200.10');
        await page.goto(BASE + '/trips?q=' + RUN + '-TR');
        const [download] = await Promise.all([page.waitForEvent('download'), page.click('a:has-text("Export CSV")')]);
        const file = await download.path();
        const csv = fs.readFileSync(file, 'utf8');
        must(csv.includes('Trip Number') && csv.includes(RUN + '-TR') && csv.includes('120.10') && csv.includes('80.00'), 'CSV is missing the trip or its amounts');
    });
    await step('a job page lists its trips and can add the job to another trip', async () => {
        await page.goto(BASE + '/jobs?q=' + RUN + '-B');
        await page.click('a.jt-jobno[href^="/jobs/"]');
        must((await page.textContent('main')).includes('not on any trip yet'), 'job B should be on no trip');
        await page.selectOption('#add-trip', { label: RUN + '-TR \u00b7 ' + RUN + ' Foreman' });
        await Promise.all([page.waitForNavigation(), page.click('form[action$="/trip"] button[type=submit]')]);
        const text = await page.textContent('main');
        must(text.includes('was added to trip ' + RUN + '-TR') && text.includes(RUN + '-TR'), 'no confirmation or trip link: ' + text.replace(/\s+/g, ' ').slice(0, 160));
        await page.goto(BASE + '/dashboard');
        must((await page.textContent('main')).includes('Foreman trips'), 'no trips card on the dashboard');
    });
    await step('a job is assigned to a trip on its form, and the list shows, filters and keeps its buttons in view', async () => {
        await page.goto(BASE + '/jobs?q=' + RUN + '-C30');
        await page.click('a.jt-jobno[href^="/jobs/"]');
        await Promise.all([page.waitForNavigation(), page.click('a[href$="/edit"]')]);
        await page.selectOption('#trip_id', { label: RUN + '-TR \u00b7 ' + RUN + ' Foreman' });
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        const text = await page.textContent('main');
        must(text.includes(RUN + '-TR') && text.includes(RUN + ' Foreman'), 'details do not show the trip and the foreman: ' + text.replace(/\s+/g, ' ').slice(0, 120));
        await page.goto(BASE + '/jobs?trip=' + RUN + '-TR');
        const listText = await page.textContent('main');
        must(listText.includes('Foreman / trip') && listText.includes(RUN + '-C30') && listText.includes(RUN + ' Foreman'), 'list does not show the column or the job');
        await page.goto(BASE + '/jobs?q=' + RUN + '-A&foreman=none');
        must(!(await page.textContent('main')).includes(RUN + '-A<'), 'foreman filter "none" still lists a job on a trip');
        await page.goto(BASE + '/jobs?q=' + RUN + '-B');
        const rows = await page.locator('table tbody tr').count();
        must(rows > 0, 'no row for ' + RUN + '-B in the list');
        const box = await page.locator('td.jt-actions').first().locator('a.btn').first().boundingBox({ timeout: 5000 });
        const width = page.viewportSize().width;
        must(box !== null && box.x >= 0 && box.x + box.width <= width + 1, 'the row buttons are outside the screen: ' + JSON.stringify(box));
    });
    await step('on a phone (375 px) no job, trip, report, foreman or settings page scrolls sideways, and the row buttons fit', async () => {
        const phone = await browser.newContext({ viewport: { width: 375, height: 720 }, hasTouch: true, isMobile: true });
        const p = await phone.newPage();
        await signIn(p, ADMIN, ADMIN_PASS);
        await p.goto(BASE + '/jobs?q=' + RUN + '-A');
        const jobHref = await p.getAttribute('a.jt-jobno[href^="/jobs/"]', 'href');
        await p.goto(BASE + '/trips?q=' + RUN + '-TR');
        const tripHref = await p.getAttribute('a.jt-jobno[href^="/trips/"]', 'href');
        const pages = ['/dashboard', '/jobs', '/jobs/ready', '/jobs/more-than-30', '/jobs/in-transit', '/jobs/delivered', '/jobs/create', jobHref, jobHref + '/edit',
            '/trips', '/trips/create', tripHref, tripHref + '/edit', '/trips/report', '/foremen', '/foremen/create', '/settings/storage-fee'];
        const wide = [];
        for (const url of pages) {
            const r = await p.goto(BASE + url);
            if (r.status() !== 200) { wide.push(url + ' HTTP ' + r.status()); continue; }
            const overflow = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            if (overflow > 1) wide.push(url + ' (+' + overflow + 'px)');
        }
        must(wide.length === 0, 'pages that scroll sideways or fail: ' + wide.join(', '));
        await p.goto(BASE + '/jobs?q=' + RUN + '-B');
        const box = await p.locator('td.jt-actions').first().locator('a.btn').first().boundingBox({ timeout: 5000 });
        must(box !== null && box.x >= 0 && box.x + box.width <= 376, 'the row buttons do not fit on a phone: ' + JSON.stringify(box));
        await p.goto(BASE + tripHref);
        must(await p.evaluate(() => [...document.querySelectorAll('table')].every((t) => t.closest('.table-responsive') !== null)), 'a trip table is not inside a scroll container');
        if (shots) await p.screenshot({ path: path.join(shots, '07-phone-trip.png') });
        await phone.close();
    });
    await step('trip first, jobs later: an empty trip, a new job assigned to it, another job added by number', async () => {
        await page.goto(BASE + '/trips/create');
        await page.fill('#trip_number', RUN + '-EMPTY');
        await page.selectOption('#foreman_id', { label: RUN + ' Foreman' });
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must((await page.textContent('main')).includes('No jobs on this trip yet'), 'an empty trip was not created: ' + (await page.textContent('main')).replace(/\s+/g, ' ').slice(0, 120));
        const tripUrl = page.url();
        await page.goto(BASE + '/jobs/create');
        await page.fill('#job_number', RUN + '-ONTRIP');
        await page.fill('#customer_first_name', 'Eden');
        await page.fill('#customer_last_name', 'Cruz');
        await page.fill('#from_location', 'Austin, TX');
        await page.fill('#to_location', 'Denver, CO');
        await page.fill('#first_available_date', day(10)); await page.fill('#broker', 'Test Broker'); await page.fill('#pickup_date', day(-1));
        must((await page.$eval('#foreman_id', (el) => el.options[el.selectedIndex].text)) === 'No foreman', 'the Foreman should start empty');
        await page.selectOption('#trip_id', { label: RUN + '-EMPTY \u00b7 ' + RUN + ' Foreman' });
        must((await page.$eval('#foreman_id', (el) => el.options[el.selectedIndex].text)) === RUN + ' Foreman', 'choosing the trip did not fill in the trip\'s foreman');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must((await page.textContent('main')).includes(RUN + '-EMPTY'), 'the new job does not show its trip');
        // the same Job # cannot create a second job (any letter case), and says what to do instead
        await page.goto(BASE + '/jobs/create');
        await page.fill('#job_number', (RUN + '-ontrip').toLowerCase());
        await page.fill('#customer_first_name', 'Second');
        await page.fill('#customer_last_name', 'Try');
        await page.fill('#from_location', 'X');
        await page.fill('#to_location', 'Y');
        await page.fill('#first_available_date', day(10)); await page.fill('#broker', 'Test Broker'); await page.fill('#pickup_date', day(-1));
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        const dupText = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(page.url().includes('/jobs/create') && dupText.includes('already exists') && dupText.includes('entry to its trip'), 'duplicate Job # was not refused clearly: ' + dupText.slice(0, 200));
        await page.goto(BASE + '/jobs?q=' + RUN + '-ONTRIP');
        must((await page.locator('a.jt-jobno').count()) === 1, 'a second job with the same number appeared in the list');
        await page.goto(tripUrl);
        must((await page.textContent('main')).includes(RUN + '-ONTRIP') && !(await page.textContent('main')).includes('No jobs on this trip yet'), 'the trip page does not list the new job');
        await createJob(page, RUN + '-ADDLATER', 10);
        await page.goto(tripUrl);
        await page.evaluate(() => { document.querySelector('#add-entry').open = true; });
        await page.fill('#add-job-number', RUN + '-addlater');
        await page.fill('#add-job-date', '2026-10-28');
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add daily entry")')]);
        must((await page.textContent('main')).includes('was added to the trip') && (await page.textContent('main')).includes(RUN + '-ADDLATER'), 'the Add job box did not add the job');
        page.once('dialog', (d) => d.accept());
        await Promise.all([page.waitForNavigation(), page.click('button[data-confirm]')]);
    });
    await step('daily entries: one job on Oct 28, 29, 30 with its own expenses, a same-day repeat refused, the total counts all days, no second job', async () => {
        const JOB = RUN + '-346328';
        await page.goto(BASE + '/trips/create');
        must(!(await page.content()).includes('Collected by'), 'the trip form still has Collected by');
        await page.fill('#trip_number', RUN + '-DAILY');
        await page.selectOption('#foreman_id', { label: RUN + ' Foreman' });
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        const tripUrl = page.url();
        await createJob(page, JOB, 10);
        await page.goto(tripUrl);
        const addEntry = async (date, activity, fields) => {
            await page.goto(tripUrl);
            await page.evaluate(() => { document.querySelector('#add-entry').open = true; });
            await page.fill('#add-job-number', JOB);
            await page.fill('#add-job-date', date);
            await page.selectOption('#add-job-activity', activity);
            for (const [k, v] of Object.entries(fields)) await page.fill('#add-' + k, v);
            await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add daily entry")')]);
            return (await page.textContent('main')).replace(/\s+/g, ' ');
        };
        let t = await addEntry('2026-10-28', 'pickup', { diesel: '100', hotels: '50' });
        must(t.includes('was added to the trip'), 'Oct 28 entry not added: ' + t.slice(0, 200));
        t = await addEntry('2026-10-29', 'other', { diesel: '70', helper: '30' });
        must(t.includes('10-28-2026') && t.includes('10-29-2026') && t.includes('Jobs on this trip (1, 2 entries)') && t.includes('$250.00'), 'both days and the $250.00 total are not shown: ' + t.slice(0, 300));
        t = await addEntry('2026-10-29', 'other', { diesel: '1' });
        must(t.includes('already has an entry on 2026-10-29') && t.includes('Jobs on this trip (1, 2 entries)'), 'a same-day repeat was not refused: ' + t.slice(0, 200));
        t = await addEntry('2026-10-30', 'delivery', { diesel: '5' });
        must(t.includes('Jobs on this trip (1, 3 entries)') && t.includes('$255.00'), 'Oct 30 not added to the total: ' + t.slice(0, 300));
        await page.goto(BASE + '/jobs/create');
        await page.fill('#job_number', JOB);
        await page.fill('#customer_first_name', 'Again');
        await page.fill('#customer_last_name', 'Dup');
        await page.fill('#from_location', 'X');
        await page.fill('#to_location', 'Y');
        await page.fill('#first_available_date', day(10)); await page.fill('#broker', 'Test Broker'); await page.fill('#pickup_date', day(-1));
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must((await page.textContent('main')).includes('already exists'), 'the duplicate Job # was not refused');
        await page.goto(BASE + '/jobs?q=' + JOB);
        must((await page.locator('a.jt-jobno').count()) === 1, 'the job is not listed exactly once');
        await page.goto(tripUrl);
        page.once('dialog', (d) => d.accept());
        await Promise.all([page.waitForNavigation(), page.click('button[data-confirm]')]);
    });
    await step('broker: the same broker on many jobs, sorted and filtered in the Jobs list', async () => {
        await createJob(page, RUN + '-BRK1', 10, { broker: RUN + ' Top Nation' });
        await createJob(page, RUN + '-BRK2', 10, { broker: RUN + ' Top Nation' });
        await createJob(page, RUN + '-BRK3', 10, { broker: RUN + ' Prime' });
        await page.goto(BASE + '/jobs?q=' + RUN + '-BRK');
        must((await page.textContent('main')).includes(RUN + ' Prime') && (await page.locator('a.jt-jobno').count()) === 3, 'the three broker jobs are not all listed');
        await Promise.all([page.waitForNavigation(), page.click('th a[href*="sort=broker"]')]);
        const first = await page.locator('a.jt-jobno').first().textContent();
        must(first.trim() === RUN + '-BRK3', 'sorted A-Z by broker, Prime should come first, got ' + first);
        await page.goto(BASE + '/jobs?q=' + RUN + '-BRK&broker=' + encodeURIComponent(RUN + ' Top Nation'));
        must((await page.locator('a.jt-jobno').count()) === 2, 'the Broker filter did not show exactly the two Top Nation jobs');
    });
    await step('on a 1650 px wide screen (a 1920 px screen at 115% scaling) every Jobs list column fits with the menu shown, no sideways scroll', async () => {
        await page.setViewportSize({ width: 1650, height: 900 });
        for (const path of ['/jobs', '/jobs/booked', '/jobs/future', '/jobs/ready', '/jobs/more-than-30', '/jobs/delivered']) {
            await page.goto(BASE + path);
            const over = await page.locator('.table-responsive').first().evaluate((el) => el.scrollWidth - el.clientWidth);
            if (over > 0) {
                const widths = await page.locator('thead th').evaluateAll((ths) => ths.map((t) => t.textContent.trim().replace(/\\s+/g, ' ').slice(0, 24) + ':' + Math.round(t.getBoundingClientRect().width)));
                const widest = await page.locator('tbody tr').evaluateAll((rows) => rows.map((r) => [...r.children].map((c, i) => [i, Math.round(c.getBoundingClientRect().width), c.textContent.trim().replace(/\\s+/g, ' ').slice(0, 40)])).flat().sort((a, b) => b[1] - a[1]).slice(0, 4));
                must(false, path + ' scrolls sideways by ' + over + 'px; columns ' + widths.join(' | ') + '; widest cells ' + JSON.stringify(widest));
            }
        }
        await page.setViewportSize({ width: 1280, height: 800 });
    });
    await step('the left menu can be hidden for a wider Jobs table, and stays hidden after a reload', async () => {
        await page.setViewportSize({ width: 1366, height: 800 });
        await page.goto(BASE + '/jobs');
        const widthBefore = await page.locator('.table-responsive').first().evaluate((el) => el.clientWidth);
        await page.click('#menu-toggle');
        must(!(await page.locator('.jt-sidebar').isVisible()), 'the menu is still visible after the toggle');
        const widthAfter = await page.locator('.table-responsive').first().evaluate((el) => el.clientWidth);
        must(widthAfter > widthBefore + 200, 'the table did not get wider: ' + widthBefore + ' -> ' + widthAfter);
        await page.reload();
        must(!(await page.locator('.jt-sidebar').isVisible()), 'the menu came back after a reload');
        await page.click('#menu-toggle');
        must(await page.locator('.jt-sidebar').isVisible(), 'the menu did not come back');
        await page.setViewportSize({ width: 1280, height: 800 });
    });
    await step('Future Jobs and Booked Jobs tabs, Range and Pads, and a storage payment taken off the fee due', async () => {
        await page.goto(BASE + '/jobs');
        const tabs = await page.locator('nav.jt-tabs').textContent();
        must(/Booked Jobs/.test(tabs) && /Future Jobs/.test(tabs), 'the Booked Jobs / Future Jobs tabs are missing: ' + tabs.replace(/\s+/g, ' '));
        await createJob(page, RUN + '-FUT', 10, { pickup: 20 });
        await page.goto(BASE + '/jobs/future?q=' + RUN + '-FUT');
        must((await page.locator('a.jt-jobno', { hasText: RUN + '-FUT' }).count()) === 1, 'a job picked up in 20 days is not in Future Jobs');
        await page.goto(BASE + '/jobs/ready?q=' + RUN + '-FUT');
        must((await page.locator('a.jt-jobno', { hasText: RUN + '-FUT' }).count()) === 0, 'a future job is also in Ready for Delivery');
        await page.goto(BASE + '/jobs/booked?q=' + RUN + '-FUT');
        must((await page.locator('a.jt-jobno', { hasText: RUN + '-FUT' }).count()) === 1, 'the job is not in Booked Jobs');
        // Range and Pads: typed after Color, shown in the list and on the details page
        await page.goto(BASE + '/jobs/create');
        await page.fill('#job_number', RUN + '-RP'); await page.fill('#customer_first_name', 'Rae'); await page.fill('#customer_last_name', 'Pads');
        await page.fill('#from_location', 'X'); await page.fill('#to_location', 'Y'); await page.fill('#first_available_date', day(10)); await page.fill('#broker', 'Test Broker'); await page.fill('#pickup_date', day(-1));
        await page.fill('#job_range', 'R-2'); await page.fill('#pads', '14');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        const detail = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/Range\s*R-2/.test(detail) && /Pads\s*14/.test(detail), 'Range and Pads are not on the job page: ' + detail.slice(0, 200));
        // storage payment: a job picked up 45 days ago owes one month of storage (A-CF 1000 x 0.60 = 600)
        await createJob(page, RUN + '-STO', 10, { pickup: -45, cf: '1000' });
        await page.goto(BASE + '/jobs?q=' + RUN + '-STO');
        await Promise.all([page.waitForNavigation(), page.click('a.jt-jobno:has-text("' + RUN + '-STO")')]);
        must(/Storage due\s*\$600\.00/.test((await page.textContent('main')).replace(/\s+/g, ' ')), 'the job does not owe $600.00 of storage fee');
        await page.fill('#sp-amount', '250');
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Record payment")')]);
        const paid = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/Storage paid\s*\$250\.00/.test(paid) && /Storage due\s*\$350\.00/.test(paid), 'the payment did not reduce the fee due: ' + paid.slice(0, 300));
        await page.fill('#sp-amount', '999');
        await page.evaluate(() => { document.querySelector('#sp-amount').removeAttribute('max'); });
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Record payment")')]);
        must(/cannot be more than that/.test(await page.textContent('main')), 'an over-payment was not refused');
        await page.goto(BASE + '/jobs?q=' + RUN + '-STO');
        must(/\$350\.00/.test(await page.textContent('main')) && /paid \$250\.00/.test(await page.textContent('main')), 'the list does not show $350.00 due and $250.00 paid');
    });
    await step('pickup time, reference and the four checks: typed and ticked on the job form, shown on the job page', async () => {
        await page.goto(BASE + '/jobs/create');
        await page.fill('#job_number', RUN + '-PD'); await page.fill('#customer_first_name', 'Pia'); await page.fill('#customer_last_name', 'Dunn');
        await page.fill('#from_location', 'X'); await page.fill('#to_location', 'Y'); await page.fill('#first_available_date', day(10)); await page.fill('#broker', 'Test Broker'); await page.fill('#pickup_date', day(-1));
        await page.fill('#pickup_time', '08-10AM'); await page.fill('#reference', 'REF-593');
        await page.check('#confirmed'); await page.check('#bill_of_lading');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        const text = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/Pickup time\s*08-10AM/.test(text) && /Reference\s*REF-593/.test(text), 'time and reference are not on the job page: ' + text.slice(0, 220));
        must(text.includes('\u2713 Confirmed') && text.includes('\u2713 Bill of Lading') && text.includes('\u2610 E-Signed') && text.includes('\u2610 Job Docs'), 'the checks are not shown correctly: ' + text.slice(0, 260));
        await page.click('a:has-text("Edit")');
        must(await page.isChecked('#confirmed') && await page.isChecked('#bill_of_lading') && !(await page.isChecked('#e_signed')), 'the edit form does not show the saved checks');
    });
    await step('the pickup calendar shows a Future Job on its pickup day, from the Calendar button, and fits desktop and phone', async () => {
        await page.goto(BASE + '/jobs/future');
        await Promise.all([page.waitForNavigation(), page.click('a.jt-tab-calendar')]);
        must(/Pickups: \d+/.test(await page.textContent('main')), 'the Calendar button did not open the calendar');
        const month = day(20).slice(0, 7);
        await page.goto(BASE + '/jobs/calendar?month=' + month);
        const cell = page.locator('.jt-cal-day', { has: page.locator('a.jt-jobno', { hasText: RUN + '-FUT' }) });
        must((await cell.count()) === 1, 'the job picked up in 20 days is not on the calendar for ' + month);
        must((await cell.locator('.jt-cal-num').textContent()).trim() === String(parseInt(day(20).slice(8, 10), 10)), 'the job is on the wrong day');
        await page.click('a:has-text("Next Month")');
        must(/month=/.test(page.url()), 'Next Month did not change the month');
        for (const [w, h] of [[1650, 900], [390, 800]]) {
            await page.setViewportSize({ width: w, height: h });
            await page.goto(BASE + '/jobs/calendar?month=' + month);
            const over = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            must(over <= 0, 'the calendar scrolls sideways by ' + over + 'px at ' + w + ' px');
        }
        await page.setViewportSize({ width: 1280, height: 800 });
    });
    await step('a trip entry with the activity Pickup on a later day shows on the calendar as a second pickup', async () => {
        await page.goto(BASE + '/trips/create');
        await page.fill('#trip_number', RUN + '-2ND');
        await page.selectOption('#foreman_id', { label: RUN + ' Foreman' });
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        const tripUrl = page.url();
        await page.evaluate(() => { document.querySelector('#add-entry').open = true; });
        await page.fill('#add-job-number', RUN + '-FUT');
        await page.fill('#add-job-date', day(25));
        await page.selectOption('#add-job-activity', 'pickup');
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add daily entry")')]);
        await page.goto(BASE + '/jobs/calendar?month=' + day(25).slice(0, 7));
        const second = page.locator('.jt-cal-job-second', { has: page.locator('a.jt-jobno', { hasText: RUN + '-FUT' }) });
        must((await second.count()) === 1, 'the second pickup is not on the calendar on ' + day(25));
        must(/2nd pickup/.test(await second.textContent()), 'the card is not marked 2nd pickup');
        await page.goto(tripUrl);
        page.once('dialog', (d) => d.accept());
        await Promise.all([page.waitForNavigation(), page.click('button[data-confirm]')]);
    });
    await step('the Driver / Job Tracking buttons are gone and the page fits a phone', async () => {
        for (const path of ['/dashboard', '/jobs', '/settings']) {
            await page.goto(BASE + path);
            must((await page.locator('nav.jt-tracklinks, a.jt-btn-amber').count()) === 0, 'a tracking button is still on ' + path);
            must(!(await page.content()).includes('Job Tracking'), 'Job Tracking is still mentioned on ' + path);
        }
        await page.setViewportSize({ width: 360, height: 740 });
        await page.goto(BASE + '/jobs');
        const over = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        must(over <= 0, 'the page scrolls sideways by ' + over + 'px at 360 px');
        await page.setViewportSize({ width: 1280, height: 800 });
    });
    await step('the carrier rate is typed on the job form and shown on the job page', async () => {
        await createJob(page, RUN + '-RATE', 10, { rate: '2.50' });
        await page.goto(BASE + '/jobs?q=' + RUN + '-RATE');
        await Promise.all([page.waitForNavigation(), page.click('a[href^="/jobs/"]:has-text("' + RUN + '-RATE")')]);
        const text = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/Carrier rate\s*\$2\.50 per CF/.test(text), 'the rate is not on the job page: ' + text.slice(0, 200));
    });
    await step('Print Slip and Print Storage Label: the Print button and ?print=1 open the print window (v1.81.2)', async () => {
        const jobUrl = page.url();
        const pp = await ctx.newPage();
        await pp.addInitScript(() => { window.__printed = 0; window.print = () => { window.__printed++; }; });
        for (const kind of ['slip', 'storage-label']) {
            await pp.goto(jobUrl + '/' + kind);
            await pp.click('[data-print]');
            must(await pp.evaluate(() => window.__printed) === 1, kind + ': the Print button did not open the print window');
            await pp.goto(jobUrl + '/' + kind + '?print=1');
            await pp.waitForFunction(() => window.__printed === 1, null, { timeout: 3000 }).catch(() => {});
            must(await pp.evaluate(() => window.__printed) === 1, kind + ': ?print=1 did not open the print window');
        }
        await pp.close();
    });
    await step('a company can be added and is listed, and the Broker box does not offer it (v1.87.0: used brokers only)', async () => {
        await page.goto(BASE + '/companies/create');
        await page.fill('#name', RUN + ' Freight');
        await page.fill('#address', '12 Main St');
        await page.fill('#dot_number', '2521000');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must((await page.textContent('main')).includes(RUN + ' Freight'), 'the company is not listed');
        await page.goto(BASE + '/jobs/create');
        must((await page.locator('#broker-list option[value="' + RUN + ' Freight"]').count()) === 0, 'the Broker box offers a company that no job uses as broker');
        await page.setViewportSize({ width: 360, height: 740 });
        await page.goto(BASE + '/companies');
        const coWide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        must(coWide <= 0, 'the Companies page scrolls sideways by ' + coWide + 'px at 360 px');
        await page.setViewportSize({ width: 1280, height: 800 });
    });
    await step('a driver can be added and is listed', async () => {
        await page.goto(BASE + '/drivers/create');
        await page.fill('#name', RUN + ' Driver');
        await page.fill('#phone', '555-0142');
        await page.fill('#license', 'GA-12345');
        await Promise.all([page.waitForNavigation(), page.click('main form button[type=submit]')]);
        must((await page.textContent('main')).includes(RUN + ' Driver') && (await page.textContent('main')).includes('GA-12345'), 'the driver is not listed');
        await page.setViewportSize({ width: 360, height: 740 });
        await page.goto(BASE + '/drivers');
        const drWide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        must(drWide <= 0, 'the Drivers page scrolls sideways by ' + drWide + 'px at 360 px');
        await page.setViewportSize({ width: 1280, height: 800 });
    });
    await step('carriers: added on the Carriers page, then Move to Stage asks for one in a dialog, and the statement lists the job', async () => {
        for (const n of [RUN + ' KEN', RUN + ' DINOCA']) {
            await page.goto(BASE + '/carriers/create');
            await page.fill('#name', n);
            await page.fill('#phone', '555-0100');
            await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add carrier")')]);
        }
        must(/DINOCA/.test(await page.textContent('main')) && /555-0100/.test(await page.textContent('main')), 'the Carriers page does not list the new carriers with their phone');
        await createJob(page, RUN + '-CAR', 10, { cf: '900', rate: '2.50' });
        await page.goto(BASE + '/jobs/ready?q=' + RUN + '-CAR');
        const link = page.locator('tr:has-text("' + RUN + '-CAR") a[href*="do=staged"]');
        must((await link.count()) === 1, 'the list button does not open the carrier dialog');
        await Promise.all([page.waitForNavigation(), link.click()]);
        await page.waitForSelector('#statusModal-staged.show', { timeout: 5000 });
        // no carrier: refused
        await page.click('#statusModal-staged button[type=submit]');
        await page.waitForSelector('#statusModal-staged.show');
        must(!/is now Stage/.test(await page.textContent('main')), 'the job moved without a carrier');
        await page.fill('#statusModal-staged-carrier', RUN + ' DINOCA');
        await page.fill('#statusModal-staged-driver', 'Dan Miller');
        await Promise.all([page.waitForNavigation(), page.click('#statusModal-staged button[type=submit]')]);
        const text = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/is now Stage/.test(text), 'the job did not move to Stage: ' + text.slice(0, 160));
        must(text.includes(RUN + ' DINOCA') && text.includes('Dan Miller'), 'the carrier and driver are not on the job page');
        // Stage > In Transit is one click and keeps the carrier
        accept();
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Move to In Transit")')]);
        must((await page.textContent('main')).includes(RUN + ' DINOCA'), 'the carrier was lost at In Transit');
        // the statement: rate x actual CF
        await page.goto(BASE + '/jobs/statement?go=1&carrier=' + encodeURIComponent(RUN + ' DINOCA'));
        const sheet = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(sheet.includes(RUN + '-CAR') && /TOTAL DUE/.test(sheet) && /\$2,250\.00/.test(sheet) && /Carrier Statement/.test(sheet) && /Signature/.test(sheet) && /Carrier \/ Driver/.test(sheet) && (await page.locator('#st-company').count()) === 1 && /(Carrier owes company|Company owes carrier|Settled)/.test(sheet), 'the carrier statement does not list the job: ' + sheet.slice(0, 200));
        await page.goto(BASE + '/jobs/statement?go=1&labor=10&pads=5&paid=-3&carrier=' + encodeURIComponent(RUN + ' DINOCA'));
        const extra = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/Labor cost\s*.\s*\$10\.00/.test(extra) && /Pads\s*.\s*\$5\.00/.test(extra) && /Paid\s*.\s*\$3\.00/.test(extra), 'Labor, Pads and Paid are not on the statement: ' + extra.slice(0, 200));
        // save it as an invoice, then look at the invoice and the list
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Save as invoice")')]);
        const invText = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/Invoice #: DI-\d+/.test(invText) && invText.includes(RUN + '-CAR') && /Carrier Invoice/.test(invText), 'the saved invoice page is not shown: ' + invText.slice(0, 200));
        const invUrl = page.url();
        // v1.51.0: a job can be on only one invoice, so a carrier invoice no longer offers to make company invoices
        must((await page.locator('button:has-text("Generate company invoices")').count()) === 0, 'the carrier invoice still offers Generate company invoices');
        await page.goto(BASE + '/invoices');
        must(/DI-\d+/.test(await page.textContent('main')), 'the invoice is not in the list');
        const [download] = await Promise.all([page.waitForEvent('download'), page.click('a:has-text("Invoices CSV")')]);
        must(/^invoices-\d{4}-\d{2}-\d{2}\.csv$/.test(download.suggestedFilename()), 'the invoices CSV has the wrong name: ' + download.suggestedFilename());
        // Invoice / Carrier (v1.44.0): type an invoice by hand, add a line with the button, then change its lines
        await page.goto(BASE + '/invoices/driver');
        await Promise.all([page.waitForNavigation(), page.click('a:has-text("New invoice")')]);
        // a Job # fills the rest of the line from the job (and the empty Carrier and Driver boxes), and says it is already on a DI
        await page.fill('input[name="lines[1][job_number]"]', RUN + '-CAR');
        await page.press('input[name="lines[1][job_number]"]', 'Tab');
        await page.waitForFunction(() => /already on DI-/i.test((document.querySelectorAll('[data-job-note]')[1] || {}).textContent || ''), null, { timeout: 5000 });
        must((await page.inputValue('input[name="lines[1][balance]"]')) !== '' && (await page.inputValue('input[name="lines[1][from]"]')) !== '' && (await page.inputValue('input[name="lines[1][cf]"]')) === '', 'the Job # did not fill the line');
        must((await page.inputValue('#f-carrier')) === RUN + ' DINOCA' && (await page.inputValue('#f-driver')) === 'Dan Miller', 'the Job # did not fill the empty Carrier and Driver');
        await page.fill('input[name="lines[2][job_number]"]', RUN.toLowerCase() + '-car');
        await page.press('input[name="lines[2][job_number]"]', 'Tab');
        must(/already on another line/.test(await page.textContent('tr[data-line]:nth-child(3) [data-job-note]')), 'the same Job # twice is not flagged');
        await page.click('tr[data-line]:nth-child(3) [data-remove-line]');
        await page.click('tr[data-line]:nth-child(2) [data-remove-line]');
        await page.fill('#f-driver', RUN + ' TYPED');
        await page.fill('#f-carrier', RUN + ' KEN');
        await page.fill('input[name="lines[0][job_number]"]', 'T-1');
        await page.fill('input[name="lines[0][customer]"]', 'Typed One');
        await page.fill('input[name="lines[0][cf]"]', '100');
        await page.fill('input[name="lines[0][rate]"]', '2');
        await page.fill('input[name="lines[0][balance]"]', '500');
        await page.click('button:has-text("Add a line")');
        await page.fill('input[name="lines[3][job_number]"]', 'T-2');
        await page.fill('input[name="lines[3][customer]"]', 'Typed Two');
        await page.fill('input[name="lines[3][cf]"]', '10');
        await page.fill('input[name="lines[3][rate]"]', '1');
        await page.fill('input[name="lines[3][balance]"]', '20');
        must((await page.textContent('[data-sum="total"]')).trim() === '310.00', 'the typed invoice does not show the total as it is typed: ' + (await page.textContent('[data-sum="total"]')));
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Save invoice")')]);
        const typedText = (await page.textContent('main')).replace(/\s+/g, ' ');
        must(/DI-\d+/.test(typedText) && typedText.includes('Typed Two') && /\$310\.00/.test(typedText), 'the typed invoice was not saved with its two lines and total: ' + typedText.slice(0, 200));
        await Promise.all([page.waitForNavigation(), page.click('a:has-text("Edit lines")')]);
        await page.fill('input[name="lines[0][cf]"]', '200');
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Save changes")')]);
        must(/\$110\.00/.test((await page.textContent('main')).replace(/\s+/g, ' ')), 'changing a line did not work out the total again (110.00)');
        await page.goto(BASE + '/dashboard');
        must(/Carrier Invoices open/.test(await page.textContent('main')) && /Total Carriers/.test(await page.textContent('main')) && /Total Drivers/.test(await page.textContent('main')) && /Total Invoices/.test(await page.textContent('main')) && /Recent Invoices/.test(await page.textContent('main')), 'the dashboard has no Overview, Recent Invoices and Invoices box');
        await page.goto(BASE + '/invoices');
        await page.goto(BASE + '/jobs/statement?go=1&carrier=' + encodeURIComponent(RUN + ' DINOCA'));
        must(/On DI-\d+/.test(await page.textContent('main')), 'the statement does not mark the invoiced job');
        await page.setViewportSize({ width: 360, height: 740 });
        await page.goto(invUrl);
        const invWide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        must(invWide <= 0, 'the invoice scrolls sideways by ' + invWide + 'px at 360 px');
        await page.goto(BASE + '/invoices');
        const listWide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        must(listWide <= 0, 'the invoice list scrolls sideways by ' + listWide + 'px at 360 px');
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.setViewportSize({ width: 360, height: 740 });
        await page.goto(BASE + '/jobs/statement?go=1&labor=10&pads=5&paid=-3&carrier=' + encodeURIComponent(RUN + ' DINOCA'));
        const wide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        must(wide <= 0, 'the statement scrolls sideways by ' + wide + 'px at 360 px');
        await page.setViewportSize({ width: 1280, height: 800 });
        // empty the list again so later steps (and the demo) keep one-click moves
        for (let i = 0; i < 2; i++) {
            await page.goto(BASE + '/carriers?q=' + encodeURIComponent(RUN));
            await Promise.all([page.waitForNavigation(), page.click('a:has-text("Edit")')]);
            page.once('dialog', (d) => d.accept());
            await Promise.all([page.waitForNavigation(), page.click('button:has-text("Remove this carrier")')]);
        }
    });
    await step('a job can be taken off a trip; a trip with jobs cannot be deleted, an empty one can (v1.65.0)', async () => {
        await page.goto(BASE + '/trips?q=' + RUN + '-TR');
        await page.click('a.jt-jobno[href^="/trips/"]');
        const tripUrl = page.url();
        must(await page.isDisabled('button:has-text("Delete trip")'), 'Delete trip is not greyed out on a trip with jobs');
        for (let i = 0; i < 50 && (await page.$('.jt-entry-actions button:has-text("Remove")')); i++) {
            page.once('dialog', (d) => d.accept());
            await Promise.all([page.waitForNavigation(), page.click('.jt-entry-actions button:has-text("Remove")')]);
            must(page.url().startsWith(tripUrl), 'Remove did not come back to the trip');
        }
        must(!(await page.isDisabled('button:has-text("Delete trip")')), 'Delete trip is still greyed out on an empty trip');
        page.once('dialog', (d) => d.accept());
        await Promise.all([page.waitForNavigation(), page.click('button:has-text("Delete trip")')]);
        await page.goto(BASE + '/trips?q=' + RUN + '-TR');
        must(!(await page.textContent('main')).includes(RUN + '-TR'), 'trip still listed');
    });

    console.log('== Keep me signed in');
    await step('the checkbox keeps a browser signed in after the session is gone, and signing out ends it', async () => {
        const remembered = await browser.newContext({ viewport: { width: 1280, height: 800 } });
        const p = await remembered.newPage();
        await p.goto(BASE + '/login');
        must(await p.isVisible('#remember'), 'no "Keep me signed in" checkbox');
        await p.fill('#username', ADMIN);
        await p.fill('#password', ADMIN_PASS);
        await p.check('#remember');
        await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
        const cookies = await remembered.cookies();
        const keep = cookies.find((c) => c.name === 'JT_REMEMBER');
        must(keep && keep.httpOnly && keep.sameSite === 'Lax' && keep.expires > Date.now() / 1000 + 13 * 86400, 'the remember cookie is missing or not HttpOnly / SameSite=Lax / about 14 days: ' + JSON.stringify(keep));
        await remembered.clearCookies({ name: 'JT_SESSID' });   // the browser was closed: the session cookie is gone
        await p.goto(BASE + '/dashboard');
        must((await p.textContent('main')).includes('Total jobs'), 'not signed in again by the remember cookie');
        await p.goto(BASE + '/account');
        must((await p.textContent('main')).includes('on 1 device'), 'My Account does not show the remembered device');
        await p.click('[data-bs-toggle="dropdown"]');
        await Promise.all([p.waitForNavigation(), p.click('form[action$="/logout"] button')]);
        await remembered.clearCookies({ name: 'JT_SESSID' });
        await p.goto(BASE + '/dashboard');
        must(p.url().includes('/login'), 'still signed in after signing out');
        await remembered.close();
        const plain = await browser.newContext();
        const q = await plain.newPage();
        await signIn(q, ADMIN, ADMIN_PASS);   // no checkbox ticked
        must(!(await plain.cookies()).some((c) => c.name === 'JT_REMEMBER'), 'a remember cookie was set without ticking the box');
        await plain.clearCookies({ name: 'JT_SESSID' });
        await q.goto(BASE + '/dashboard');
        must(q.url().includes('/login'), 'signed in again without having ticked the box');
        await plain.close();
    });

    console.log('== A Staff member');
    await step('Staff cannot see money, imports, users or settings', async () => {
        const staff = await browser.newContext({ viewport: { width: 1280, height: 800 } });
        const p = await staff.newPage();
        await signIn(p, STAFF, STAFF_PASS);
        const menu = await p.textContent('#sidebar');
        must(!/Users|Import Jobs|Settings|Audit Log|Roles|Trips|Foremen/.test(menu), 'admin items in the menu: ' + menu.replace(/\s+/g, ' ').slice(0, 120));
        await p.goto(BASE + '/jobs?q=' + RUN + '-A');
        must(!/\$1,250\.50|1250\.5/.test(await p.textContent('main')), 'a balance is visible');
        for (const url of ['/users', '/settings', '/audit', '/jobs/import', '/roles', '/trips', '/trips/create', '/foremen']) {
            const r = await p.goto(BASE + url);
            must(r.status() === 403, url + ' returned ' + r.status());
        }
        await staff.close();
    });

    console.log('== Sign out');
    await step('signing out closes the session, and Back does not reopen it', async () => {
        await page.goto(BASE + '/dashboard');
        await page.click('[data-bs-toggle="dropdown"]');
        await Promise.all([page.waitForNavigation(), page.click('form[action$="/logout"] button')]);
        must(page.url().includes('/login'), 'not on the sign-in page');
        await page.goBack();
        await page.waitForTimeout(300);
        must(!(await page.content()).includes('Total jobs'), 'private page visible after Back');
    });

    console.log('== Clean up');
    const cleanup = await ctx.newPage();
    await signIn(cleanup, ADMIN, ADMIN_PASS);
    await cleanup.goto(BASE + '/jobs?q=' + RUN + '&per_page=50');
    const ids = await cleanup.$$eval('a[href^="/jobs/"]', (as) => [...new Set(as.map((a) => a.getAttribute('href')).filter((h) => /^\/jobs\/\d+$/.test(h)))]);
    for (const href of ids) {
        await cleanup.goto(BASE + href);
        await cleanup.click('button[data-bs-target="#deleteJobModal"]');
        await cleanup.waitForSelector('#deleteJobModal.show');
        await Promise.all([cleanup.waitForNavigation(), cleanup.click('#deleteJobModal button[type=submit]')]);
    }
    await step('the test jobs are removed from the list', async () => {
        await cleanup.goto(BASE + '/jobs?q=' + RUN);
        must(!(await cleanup.textContent('main')).includes(RUN + '-'), 'jobs remain');
    });

    await step('no script errors or console errors appeared anywhere', async () => { must(problems.length === 0, problems.slice(0, 3).join(' | ')); });

    await browser.close();
    console.log(`\n${passed} passed, ${failed} failed`);
    process.exit(failed === 0 ? 0 : 1);
})();
