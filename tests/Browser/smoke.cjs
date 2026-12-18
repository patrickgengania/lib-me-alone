
const assert = require('node:assert/strict');
const { unlink } = require('node:fs/promises');
const path = require('node:path');
const os = require('node:os');
const { chromium } = require('playwright-core');
const base = process.env.FOLIO_BROWSER_URL || 'http://127.0.0.1:8001';
const title = 'Browser Smoke ' + Date.now();
const member = 'browser-smoke-' + Date.now() + '@gmail.com';
const updatedMember = 'updated-' + member;
const password = 'Member!Browser2026';
const browserErrors = [];
const statuses = [];

async function login(page, email, secret) {
    await page.goto(base + '/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(secret);
    await page.getByRole('button', { name: 'Enter Study', exact: true }).click();
    await page.waitForURL(base + '/');
    await page.getByRole('button', { name: 'Log Out', exact: true }).waitFor();
}
async function verifyTheme(page, mode = 'dark') {
    await page.locator('.study-mantel').waitFor();
    const theme = await page.evaluate(() => ({
        background: getComputedStyle(document.documentElement).backgroundColor,
        colorScheme: getComputedStyle(document.querySelector('.study-frame')).colorScheme,
        banner: getComputedStyle(document.querySelector('.study-mantel')).backgroundImage,
        headerFirst: document.querySelector('.study-header').nextElementSibling.matches('.study-mantel'),
    }));
    assert.equal(theme.background, mode === 'dark' ? 'rgb(28, 21, 18)' : 'rgb(247, 241, 231)');
    assert.equal(theme.colorScheme, mode);
    assert.match(theme.banner, /study-mantel/);
    assert.ok(theme.headerFirst, 'The top bar must precede the mantel');
}
async function verifyLayout(page, routes, widths) {
    for (const [width, height] of widths) {
        await page.setViewportSize({ width, height });
        for (const url of routes) {
            const response = await page.goto(base + url);
            assert.equal(response.status(), 200, url);
            await page.locator('main h1').waitFor();
            await verifyTheme(page);
            await page.evaluate(() => document.fonts.ready);
            const sort = page.locator('#filter-sort');
            if (await sort.count()) assert.ok(await sort.inputValue(), 'Missing sort selection on ' + url);
            const bounds = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, width: innerWidth }));
            assert.ok(bounds.scroll <= bounds.width + 1, url + ' overflows at ' + width + ': ' + JSON.stringify(bounds));
        }
    }
}
(async () => {
    const browser = await chromium.launch({
        channel: 'chrome',
        headless: true,
    });
    let uploadedAvatar;
    try {
        const publicContext = await browser.newContext({ reducedMotion: 'reduce' });
        const staffContext = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        const memberContext = await browser.newContext({ viewport: { width: 375, height: 812 }, reducedMotion: 'reduce' });
        const publicPage = await publicContext.newPage();
        publicPage.setDefaultTimeout(10000);
        const staff = await staffContext.newPage();
        staff.setDefaultTimeout(10000);
        const reader = await memberContext.newPage();
        reader.setDefaultTimeout(10000);
        for (const page of [publicPage, staff, reader]) {
            page.on('pageerror', (error) => browserErrors.push(error.message));
            page.on('response', (res) => { if (res.status() >= 500) statuses.push(res.status() + ' ' + res.url()); });
        }
        await verifyLayout(publicPage, ['/', '/login', '/register', '/forgot-password'], [[375,812], [768,1024], [1440,1000]]);
        await publicPage.goto(base + '/');
        const clock = publicPage.locator('.study-header time');
        const instant = await clock.evaluate((element) => {
            const pageData = document.getElementById('app').dataset.page ?? document.querySelector('script[data-page="app"]').textContent;
            const timeZone = JSON.parse(pageData).props.libraryTimezone;
            if (timeZone !== 'Asia/Manila') throw new Error('Expected Philippine time in the header');
            const date = new Date(element.dateTime);
            const expectedTime = new Intl.DateTimeFormat('en-US', { timeZone, timeStyle: 'long' }).format(date);
            const expectedDate = new Intl.DateTimeFormat('en-US', { timeZone, dateStyle: 'medium' }).format(date);
            if (element.firstElementChild.textContent !== expectedTime || element.lastElementChild.textContent !== expectedDate) {
                throw new Error('Header clock does not match library date and time');
            }
            return element.dateTime;
        });
        await publicPage.waitForFunction((previous) => {
            const current = document.querySelector('.study-header time')?.dateTime;
            return Date.parse(current) > Date.parse(previous);
        }, instant);
        await publicPage.locator('.study-case').waitFor();
        await publicPage.locator('#book-inspector h2').waitFor();
        assert.equal(await publicPage.getByRole('link', { name: 'Add book' }).count(), 0);
        assert.equal(await publicPage.getByRole('button', { name: 'Edit reading details' }).count(), 0);
        assert.equal(await publicPage.locator('.study-header').getByRole('link', { name: /^(Shelves|Catalog|eBooks)$/ }).count(), 0);
        await publicPage.getByRole('button', { name: 'Open navigation' }).click();
        const guestMenu = publicPage.getByRole('navigation', { name: 'Main navigation' });
        assert.equal(await guestMenu.getByRole('link', { name: 'Catalog', exact: true }).getAttribute('href'), '/#study-search');
        assert.equal(await guestMenu.getByRole('link', { name: 'eBooks', exact: true }).getAttribute('href'), '/ebooks');
        assert.equal(await guestMenu.getByRole('link', { name: 'Dashboard', exact: true }).count(), 0);
        await guestMenu.getByRole('link', { name: 'Shelves', exact: true }).click();
        await publicPage.waitForURL((url) => url.hash === '#study-shelf');
        await guestMenu.waitFor({ state: 'hidden' });
        await publicPage.getByRole('button', { name: 'Open navigation' }).click();
        await guestMenu.getByRole('link', { name: 'eBooks', exact: true }).click();
        await publicPage.getByRole('link', { name: 'Trending Free', exact: true }).waitFor();
        assert.equal(await publicPage.getByRole('link', { name: 'Read for free', exact: true }).getAttribute('href'),
            'https://www.gutenberg.org/ebooks/1342.html.images');
        await publicPage.getByRole('link', { name: 'Kids’ Books', exact: true }).click();
        await publicPage.getByRole('heading', { name: 'The Tale of Peter Rabbit', exact: true }).waitFor();
        assert.equal(await publicPage.getByRole('link', { name: 'Read for free', exact: true }).getAttribute('href'),
            'https://www.gutenberg.org/ebooks/14838.html.images');
        assert.equal(await publicPage.getByRole('link', { name: 'Download options', exact: true }).count(), 0);
        await publicPage.getByRole('button', { name: 'Open navigation' }).click();
        await guestMenu.getByRole('link', { name: 'FAQ', exact: true }).click();
        await publicPage.getByRole('heading', { name: 'FAQ', exact: true }).waitFor();
        await publicPage.getByText('Can I return a book early?', { exact: true }).click();
        await publicPage.getByText(/The loan stays active until staff check in/).waitFor();
        await publicPage.getByRole('link', { name: 'Log In', exact: true }).click();
        await publicPage.screenshot({ path: path.join(os.tmpdir(), 'sign-in.png') });
        await publicPage.locator('#email').fill('wrong@example.test');
        await publicPage.locator('#password').fill('wrongpass');
        await publicPage.getByRole('button', { name: 'Enter Study', exact: true }).click();
        await publicPage.getByRole('alert').getByText(/couldn’t sign you in/).waitFor();

        await login(staff, 'admin@folio.test', 'FolioDesk!2026');
        await verifyTheme(staff);
        await staff.locator('.study-case').waitFor();
        await staff.getByRole('link', { name: 'Add book' }).waitFor();
        const firstBook = staff.locator('.study-book').first();
        await firstBook.hover();
        await staff.waitForFunction(() => {
            const cover = document.querySelector('.study-book:hover .study-shelf-cover');
            if (!cover) return false;
            return Math.abs(new DOMMatrix(getComputedStyle(cover).transform).m13) > 0.5;
        });
        await staff.locator('.study-home').hover();
        await staff.waitForFunction(() => {
            const cover = document.querySelector('.study-book .study-shelf-cover');
            return Math.abs(new DOMMatrix(getComputedStyle(cover).transform).m13) < 0.01;
        });
        await staff.getByRole('button', { name: 'Open navigation' }).click();
        assert.equal(await staff.getByRole('navigation', { name: 'Main navigation' })
            .getByRole('link', { name: 'Manage Books', exact: true }).getAttribute('href'), '/admin/books');
        assert.equal(await staff.getByRole('navigation', { name: 'Main navigation' })
            .getByRole('link', { name: /^(Reading Room|Favorites|Reading list|Done reading)$/ }).count(), 0);
        await staff.getByRole('navigation', { name: 'Main navigation' }).getByRole('link', { name: 'Dashboard', exact: true }).click();
        await staff.locator('h1').getByText('Library dashboard').waitFor();
        await staff.getByRole('link', { name: /Overdue loans/ }).waitFor();
        await staff.getByRole('heading', { name: 'Quick desk' }).waitFor();
        await staff.screenshot({ path: path.join(os.tmpdir(), 'dashboard-desktop.png'), fullPage: true });
        await staff.getByRole('link', { name: 'LIB ME ALONE', exact: true }).click();
        await staff.getByRole('link', { name: 'Add book' }).click();
        await staff.getByRole('button', { name: 'Add book', exact: true }).click();
        await staff.getByRole('alert').getByText('Review the following').waitFor();
        assert.equal(await staff.evaluate(() => document.activeElement.getAttribute('role')), 'alert');
        await staff.locator('#title').fill(title);
        await staff.locator('#author').fill('Browser Author');
        await staff.locator('#isbn').fill(String(Date.now()));
        await staff.locator('#publisher').fill('Test Press');
        await staff.locator('#publication_year').fill('2024');
        await staff.locator('#category_id').selectOption({ index: 1 });
        await staff.locator('#description').fill('A browser test record.');
        await staff.getByRole('button', { name: 'Add book', exact: true }).click();
        await staff.waitForURL('**/admin/books');
        await staff.getByRole('button', { name: title + ', Available', exact: true }).click();
        const editDetails = staff.getByRole('link', { name: 'Edit details' });
        const staffBook = (await editDetails.getAttribute('href')).replace(/\/edit$/, '');
        const bookId = staffBook.split('/').at(-1);
        await editDetails.click();
        await staff.locator('#publisher').fill('Updated Press');
        await staff.getByRole('button', { name: 'Save changes' }).click();
        await staff.getByText('Updated Press').waitFor();
        const copyBarcode = await staff.locator('input[id^="barcode-"]').inputValue();
        await staff.getByLabel('Shelf location').fill('Bay 12');
        await staff.getByRole('button', { name: 'Save copy' }).click();
        await staff.getByText('Copy updated.').waitFor();
        await staff.getByText(/^Change status for COPY-/).click();
        await staff.getByLabel('New copy status').selectOption('Missing');
        await staff.getByLabel('Status reason').fill('Missing from the shelf');
        await staff.getByRole('button', { name: 'Update copy status' }).click();
        await staff.getByText('0 copies available').waitFor();
        await staff.getByText(/^Change status for COPY-/).click();
        await staff.getByLabel('New copy status').selectOption('Available');
        await staff.getByLabel('Status reason').fill('Found on the shelf');
        await staff.getByRole('button', { name: 'Update copy status' }).click();
        await staff.getByText('1 copy available').waitFor();

        await reader.goto(base + '/register');
        await reader.locator('#name').fill('Browser Reader');
        await reader.locator('#email').fill(member);
        await reader.locator('#password').fill('word');
        await reader.getByText('Weak', { exact: true }).waitFor();
        await reader.locator('#password').fill('Member12!');
        await reader.getByText('Medium', { exact: true }).waitFor();
        await reader.locator('#password_confirmation').fill('Member13!');
        await reader.getByText('Passwords must match.', { exact: true }).waitFor();
        await reader.locator('#password').fill(password);
        await reader.getByText('Strong', { exact: true }).waitFor();
        await reader.locator('#password_confirmation').fill(password);
        await reader.getByText('Passwords match.', { exact: true }).waitFor();
        await reader.getByRole('button', { name: 'Create account', exact: true }).click();
        await reader.waitForURL(base + '/profile');
        await reader.getByRole('heading', { name: 'Complete your profile', exact: true }).waitFor();
        await reader.getByRole('heading', { name: 'Library card', exact: true }).waitFor();
        const profileCardNumber = (await reader.getByTestId('library-card-number').innerText()).trim();
        assert.match(profileCardNumber, /^LBMA\d{4,}$/);
        const cardBarcode = reader.getByRole('img', { name: 'Library card barcode' });
        await cardBarcode.waitFor();
        assert.equal(await cardBarcode.locator('rect[fill="black"]').count(), (profileCardNumber.length + 2) * 3 + 4);
        await reader.getByRole('button', { name: 'Fill out later', exact: true }).click();
        await reader.waitForURL(base + '/');
        await reader.locator('.study-case').waitFor();
        assert.equal(await reader.getByRole('link', { name: 'Add book' }).count(), 0);
        await reader.getByRole('searchbox', { name: 'Search' }).fill('Browser Author');
        await reader.getByRole('button', { name: 'Apply search', exact: true }).click();
        await reader.getByRole('button', { name: title + ', Available', exact: true }).click();
        await reader.getByRole('heading', { name: title, exact: true }).waitFor();

        await reader.getByRole('button', { name: 'Edit reading details' }).click();
        await reader.locator('#status').selectOption('finished');
        await reader.locator('#rating').selectOption('5');
        await reader.locator('#started_on').fill('2026-06-05');
        await reader.locator('#finished_on').fill('2026-06-10');
        await reader.locator('#review').fill('A private browser-test review.');
        await reader.getByRole('button', { name: 'Save changes', exact: true }).click();
        await reader.getByText('Finished in 6 days').waitFor();
        await reader.getByRole('button', { name: 'Open navigation' }).click();
        await reader.getByRole('navigation', { name: 'Main navigation' }).getByRole('link', { name: 'Done reading', exact: true }).click();
        await reader.waitForURL('**/reading-room?shelf=finished');
        await reader.getByRole('heading', { name: 'Reading Room', exact: true }).waitFor();
        await reader.getByRole('heading', { name: title, exact: true }).waitFor();
        await reader.getByRole('button', { name: 'Edit reading details', exact: true }).click();
        assert.equal(await reader.getByLabel('Your review').inputValue(), 'A private browser-test review.');
        await reader.keyboard.press('Escape');
        await reader.goto(base + '/user/books');
        await reader.getByLabel('Show', { exact: true }).selectOption('finished');
        await reader.waitForURL(/show=finished/);
        await reader.getByRole('button', { name: title + ', Finished reading', exact: true }).waitFor();
        await reader.getByRole('button', { name: 'Request to borrow' }).click();
        await reader.getByRole('dialog').waitFor();
        await reader.keyboard.press('Escape');
        assert.equal(await reader.getByRole('dialog').count(), 0);
        assert.equal(await reader.evaluate(() => document.activeElement.innerText.trim()), 'Request to borrow');
        await reader.getByRole('button', { name: 'Request to borrow' }).click();
        await reader.getByRole('button', { name: 'Send request' }).click();
        await reader.waitForURL('**/user/borrowings');
        await reader.getByText(title).waitFor();

        await staff.goto(base + '/admin/settings');
        await staff.locator('#loan_days').fill('1');
        await staff.getByRole('button', { name: 'Save rules', exact: true }).click();
        await staff.getByText('Library rules saved.', { exact: true }).waitFor();
        await staff.goto(base + '/admin/borrowings');
        const memberProfile = await staff.getByRole('link', { name: 'Browser Reader', exact: true }).getAttribute('href');
        const deskCardNumber = 'LBMA' + memberProfile.split('/').at(-1).padStart(4, '0');
        await staff.getByRole('button', { name: 'Approve ' + title }).click();
        await staff.getByRole('button', { name: 'Approve request', exact: true }).click();
        await staff.getByText('Request approved and loan started.').waitFor();
        await reader.goto(base + '/user/books/' + bookId);
        await reader.getByText('0 copies available').waitFor();
        await reader.locator('.study-header').getByRole('button', { name: 'Account menu', exact: true }).waitFor();
        assert.equal(await reader.locator('.study-header').getByText(/^Welcome,/).count(), 0);
        await reader.getByRole('button', { name: 'Add to favorites' }).click();
        await reader.getByRole('button', { name: 'Remove favorite' }).waitFor();
        await reader.getByRole('button', { name: 'Open navigation' }).click();
        await reader.getByRole('navigation', { name: 'Main navigation' }).getByRole('link', { name: 'Favorites', exact: true }).click();
        await reader.waitForURL('**/reading-room?shelf=favorites');
        await reader.getByRole('heading', { name: title, exact: true }).waitFor();
        await reader.getByRole('link', { name: /Notifications/ }).click();
        await reader.getByText('Your loan for ' + title + ' was approved.').waitFor();
        assert.equal(await reader.getByRole('button', { name: 'Request to borrow' }).count(), 0);
        await reader.goto(base + '/user/dashboard');
        const needsAttention = reader.getByRole('region', { name: 'Needs Attention', exact: true });
        await needsAttention.getByText(title, { exact: true }).waitFor();
        await needsAttention.getByRole('button', { name: 'Renew loan', exact: true }).click();
        await reader.getByRole('dialog', { name: 'Renew this loan?' }).getByRole('button', { name: 'Renew loan', exact: true }).click();
        await reader.getByText('Loan renewed.', { exact: true }).waitFor();
        const returnBook = reader.getByRole('button', { name: 'Return Book', exact: true });
        await returnBook.click();
        const returnDialog = reader.getByRole('dialog', { name: 'Are you sure you want to return this book early?' });
        await returnDialog.getByRole('button', { name: 'Cancel', exact: true }).click();
        await returnDialog.waitFor({ state: 'hidden' });
        await returnBook.click();
        await returnDialog.getByRole('button', { name: 'Confirm Return', exact: true }).click();
        await reader.getByText('Return requested', { exact: true }).waitFor();
        assert.equal(await returnBook.count(), 0);
        await reader.goto(base + '/user/books/' + bookId);
        await reader.getByText('0 copies available').waitFor();
        await staff.goto(base + '/admin/dashboard');
        const returnsCard = staff.getByRole('link', { name: /1 Returns to Check In/ });
        await returnsCard.getByText(/Oldest/).waitFor();
        await returnsCard.click();
        await staff.waitForURL((url) => url.pathname === '/admin/borrowings'
            && url.searchParams.get('status') === 'return_requested' && url.searchParams.get('sort') === 'oldest');
        await staff.getByRole('columnheader', { name: 'Return requested', exact: true }).waitFor();
        await staff.getByRole('button', { name: 'Mark ' + title + ' returned' }).click();
        await staff.getByRole('button', { name: 'Mark returned', exact: true }).click();
        await staff.getByText('Book marked as returned.').waitFor();
        await staff.goto(base + '/admin/dashboard');
        await staff.getByRole('link', { name: /0 Returns to Check In/ }).waitFor();
        await reader.goto(base + '/user/borrowing-history');
        await reader.getByText(title, { exact: true }).waitFor();
        await reader.getByText('Returned Early', { exact: true }).waitFor();
        await staff.goto(base + '/admin/borrowing-history?status=returned');
        await staff.getByText('Returned Early', { exact: true }).waitFor();

        await reader.goto(base + '/user/books/' + bookId);
        await reader.getByRole('button', { name: 'Request to borrow' }).click();
        await reader.getByRole('button', { name: 'Send request' }).click();
        await reader.waitForURL('**/user/borrowings');
        await staff.goto(base + '/admin/borrowings');
        await staff.getByRole('button', { name: 'Reject ' + title }).click();
        await staff.locator('#rejection_reason').fill('Requested for course reserve.');
        await staff.getByRole('button', { name: 'Reject request', exact: true }).click();
        await staff.getByText('Request rejected.').waitFor();
        await reader.goto(base + '/user/borrowing-history');
        await reader.getByText('Requested for course reserve.').waitFor();

        await reader.goto(base + '/user/books?q=Dune&show=unavailable');
        await reader.getByRole('button', { name: 'Dune, Unavailable', exact: true }).click();
        await reader.getByRole('link', { name: 'Reservation options', exact: true }).click();
        await reader.getByRole('button', { name: 'Reserve book', exact: true }).click();
        await reader.getByText(/Reservation saved/).waitFor();
        const reservedBookId = new URL(reader.url()).pathname.split('/').at(-1);
        await reader.goto(base + '/user/reservations');
        await reader.getByText('Waiting for a copy · Position 1 in line', { exact: true }).waitFor();
        await staff.goto(base + '/admin/books/' + reservedBookId + '/edit');
        await staff.locator('#quantity').fill('1');
        await staff.getByRole('button', { name: 'Save changes', exact: true }).click();
        await staff.getByText('Book updated.', { exact: true }).waitFor();
        await reader.goto(base + '/user/dashboard');
        const readyPickup = reader.getByRole('region', { name: 'Ready for Pickup', exact: true });
        await readyPickup.getByRole('link', { name: 'Dune', exact: true }).waitFor();
        assert.ok(await readyPickup.locator('time').getAttribute('datetime'));
        await readyPickup.getByRole('link', { name: 'My Reservations', exact: true }).click();
        await reader.waitForURL('**/user/reservations');
        await reader.getByRole('button', { name: 'Cancel reservation', exact: true }).click();
        await reader.getByRole('dialog').getByRole('button', { name: 'Cancel reservation', exact: true }).click();
        await reader.getByText('Reservation cancelled.', { exact: true }).waitFor();
        await reader.getByText('No reservations on this page', { exact: true }).waitFor();

        await staff.goto(base + '/admin/dashboard');
        await staff.getByRole('link', { name: 'Inventory stocktake', exact: true }).click();
        await staff.getByLabel('Shelf location', { exact: true }).fill('Bay 12');
        await staff.getByRole('button', { name: 'Start stocktake', exact: true }).click();
        await staff.waitForURL(/\/admin\/stocktakes\/\d+$/);
        await staff.getByLabel('Copy barcode').fill(copyBarcode);
        await staff.getByRole('button', { name: 'Record scan', exact: true }).click();
        await staff.getByText(copyBarcode + ' · Found.', { exact: true }).waitFor();
        assert.equal(await staff.getByLabel('Copy barcode').inputValue(), '');
        await staff.getByRole('button', { name: 'Finish stocktake', exact: true }).click();
        await staff.getByRole('dialog').getByRole('button', { name: 'Finish stocktake', exact: true }).click();
        await staff.getByText('Completed stocktake report.', { exact: true }).waitFor();
        const csvHref = await staff.getByRole('link', { name: 'Export CSV', exact: true }).getAttribute('href');
        const csv = await staff.request.get(new URL(csvHref, base).href);
        assert.ok(csv.ok());
        assert.match(await csv.text(), new RegExp(copyBarcode));

        await staff.goto(base + '/admin/dashboard');
        const quickDesk = staff.getByRole('heading', { name: 'Quick desk' }).locator('..');
        await quickDesk.getByLabel('ISBN or barcode').fill(copyBarcode);
        assert.equal(profileCardNumber, deskCardNumber);
        await quickDesk.getByLabel('Library card number').fill(profileCardNumber);
        await quickDesk.getByRole('button', { name: 'Preview transaction', exact: true }).click();
        const checkoutPreview = staff.getByRole('dialog', { name: 'Preview checkout' });
        await checkoutPreview.getByText(title, { exact: true }).waitFor();
        await checkoutPreview.getByText(copyBarcode, { exact: true }).waitFor();
        await checkoutPreview.getByText('Browser Reader', { exact: false }).waitFor();
        await checkoutPreview.getByText('Due date', { exact: true }).waitFor();
        await checkoutPreview.getByRole('button', { name: 'Confirm checkout', exact: true }).click();
        await staff.getByText('Copy checked out.', { exact: true }).waitFor();
        await staff.waitForFunction(() => document.activeElement?.id === 'desk-code');
        assert.equal(await quickDesk.getByLabel('ISBN or barcode').inputValue(), '');
        assert.equal(await quickDesk.getByLabel('Library card number').inputValue(), deskCardNumber);
        await quickDesk.getByLabel('ISBN or barcode').fill(copyBarcode);
        await quickDesk.getByLabel('ISBN or barcode').press('Enter');
        await quickDesk.getByText('This member already has an active loan for the title.', { exact: true }).waitFor();
        assert.equal(await quickDesk.getByRole('link', { name: 'Review member loans', exact: true }).getAttribute('href'), memberProfile + '#member-loans');
        await quickDesk.getByLabel('Action', { exact: true }).selectOption('in');
        await quickDesk.getByLabel('ISBN or barcode').fill(copyBarcode);
        await quickDesk.getByRole('button', { name: 'Preview transaction', exact: true }).click();
        const checkinPreview = staff.getByRole('dialog', { name: 'Preview check-in' });
        await checkinPreview.getByText(copyBarcode, { exact: true }).waitFor();
        await checkinPreview.getByRole('button', { name: 'Confirm check-in', exact: true }).click();
        await staff.getByText('Copy checked in.', { exact: true }).waitFor();
        await quickDesk.getByText('Reshelve at Bay 12.', { exact: true }).waitFor();
        await staff.waitForFunction(() => document.activeElement?.id === 'desk-code');
        assert.equal(await quickDesk.getByLabel('ISBN or barcode').inputValue(), '');
        assert.equal(await quickDesk.getByLabel('Library card number').inputValue(), deskCardNumber);

        await staff.goto(base + staffBook);
        await staff.getByRole('button', { name: 'Remove book', exact: true }).click();
        await staff.getByRole('dialog').getByRole('button', { name: 'Remove book', exact: true }).click();
        await staff.waitForURL('**/admin/books');
        await staff.getByText('Book removed from the collection.').waitFor();

        await reader.getByRole('button', { name: /^Account menu/ }).click();
        await reader.getByRole('link', { name: 'Profile', exact: true }).click();
        await reader.waitForURL(base + '/profile');
        assert.equal(await reader.getByLabel('Student ID', { exact: true }).count(), 0);
        const avatarFile = reader.locator('#profile-avatar');
        const avatarData = await reader.evaluate(() => {
            const canvas = document.createElement('canvas');
            canvas.width = 800;
            canvas.height = 500;
            const context = canvas.getContext('2d');
            context.fillStyle = '#ff0000';
            context.fillRect(0, 0, 650, 500);
            context.fillStyle = '#0000ff';
            context.fillRect(650, 0, 150, 500);
            return canvas.toDataURL().split(',')[1];
        });
        await avatarFile.setInputFiles({ name: 'preview.png', mimeType: 'image/png', buffer: Buffer.from(avatarData, 'base64') });
        const cropDialog = reader.getByRole('dialog', { name: 'Crop profile picture' });
        const cropPreview = cropDialog.getByRole('img', { name: 'Cropped profile picture preview' });
        await cropPreview.waitFor();
        await cropDialog.getByLabel('Zoom', { exact: true }).press('End');
        await cropDialog.getByLabel('Horizontal position').press('End');
        assert.deepEqual(await cropPreview.evaluate((canvas) =>
            Array.from(canvas.getContext('2d').getImageData(256, 256, 1, 1).data)), [0, 0, 255, 255]);
        await cropDialog.getByRole('button', { name: 'Use photo', exact: true }).click();
        await cropDialog.waitFor({ state: 'hidden' });
        await reader.getByRole('img', { name: 'Profile picture preview' }).waitFor();
        await reader.getByRole('button', { name: 'Save profile', exact: true }).click();
        await reader.getByText('Profile updated.', { exact: true }).waitFor();
        const savedAvatar = reader.locator('img[alt="Profile picture preview"][src^="/uploads/avatars/"]');
        await savedAvatar.waitFor();
        const savedAvatarPath = await savedAvatar.getAttribute('src');
        assert.match(savedAvatarPath, /^\/uploads\/avatars\/[A-Za-z0-9]+\.(?:webp|png)$/);
        uploadedAvatar = path.basename(savedAvatarPath);
        await reader.waitForFunction(() => document.querySelector('img[alt="Profile picture preview"]')?.naturalWidth === 512);
        assert.equal(await savedAvatar.evaluate((img) => img.naturalHeight), 512);
        await reader.getByLabel('Display name / username').fill('Reader Alias');
        await reader.locator('#email').fill(updatedMember);
        await reader.locator('#profile_current_password').fill(password);
        await reader.getByRole('button', { name: 'Save profile', exact: true }).click();
        await reader.waitForFunction((email) => document.querySelector('#email')?.value === email
            && !document.querySelector('#profile_current_password'), updatedMember);
        assert.equal(await reader.locator('#email').inputValue(), updatedMember);
        assert.equal(await reader.getByLabel('Display name / username').inputValue(), 'Reader Alias');

        const widths = [[375,812], [667,375], [768,1024], [1440,1000]];
        await verifyLayout(staff, ['/admin/dashboard', '/admin/books', '/admin/books/create', '/admin/categories', '/admin/users', '/admin/borrowings', '/admin/borrowing-history', '/admin/profile', '/admin/settings'], widths);
        await verifyLayout(reader, ['/user/dashboard', '/user/books', '/user/borrowings', '/user/borrowing-history', '/user/fines', '/user/profile', '/notifications', '/reading-room?shelf=favorites'], widths);
        await reader.goto(base + '/user/fines');
        await reader.getByText('Outstanding balance', { exact: true }).locator('..').getByText('₱0.00', { exact: true }).waitFor();
        await reader.setViewportSize({ width: 375, height: 812 });
        await reader.goto(base + '/user/books');
        await reader.screenshot({ path: path.join(os.tmpdir(), 'catalog-mobile.png'), fullPage: true });
        await reader.getByRole('button', { name: 'Switch to light mode', exact: true }).click();
        await verifyTheme(reader, 'light');
        await reader.reload();
        await verifyTheme(reader, 'light');
        await reader.getByRole('button', { name: 'Log Out', exact: true }).click();
        await reader.waitForURL(base + '/login');
        await verifyTheme(reader, 'light');
        await reader.getByRole('heading', { name: 'Enter the Study', exact: true }).waitFor();
        const blocked = await reader.goto(base + '/admin/books');
        assert.ok(blocked.url().endsWith('/login'));
        await login(reader, updatedMember, password);
        await verifyTheme(reader, 'light');
        await reader.getByRole('button', { name: 'Switch to dark mode', exact: true }).click();
        await verifyTheme(reader);
        assert.equal((await reader.goto(base + '/admin/dashboard')).status(), 403);
        assert.equal((await staff.goto(base + '/user/dashboard')).status(), 403);
        await staff.goto(base + '/admin/books');
        await staff.getByRole('button', { name: 'Log Out', exact: true }).click();
        await staff.waitForURL(base + '/login');
        await verifyTheme(staff);
        await staff.getByRole('heading', { name: 'Enter the Study', exact: true }).waitFor();
        await staff.getByText('See you again!', { exact: true }).waitFor();
        assert.deepEqual(browserErrors, []);
        assert.deepEqual(statuses, []);
        console.log('Chrome smoke passed: shared theme, role access, profile changes, catalog and copy operations, reading room, borrowing, and 80 viewport/page checks.');
    } finally {
        await browser.close();
        if (uploadedAvatar) await unlink(path.join(__dirname, '../../public/uploads/avatars', uploadedAvatar));
    }
})().catch((error) => { console.error(error, browserErrors, statuses); process.exitCode = 1; });
