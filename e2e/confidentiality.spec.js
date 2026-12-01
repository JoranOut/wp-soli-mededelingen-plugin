const { test, expect } = require('@playwright/test');
const { seedFixtures, loginAs, getRestNonce } = require('./helpers');

const TITLE = 'Geheime mededeling voor leden';
const ATTACHMENT_FILE = 'geheime-bijlage';

let fixtures;

test.beforeAll(() => {
	fixtures = seedFixtures();
});

/** Every spelling of the REST routes core accepts, in both URL forms. */
function restRoutes(id) {
	const routes = [];
	for (const base of ['mededelingen', 'Mededelingen', 'MEDEDELINGEN', 'mEdEdElInGeN']) {
		routes.push(`/wp/v2/${base}`, `/wp/v2/${base}/${id}`);
	}
	routes.push(`/WP/V2/mededelingen/${id}`, `/wp/v2/Mededelingen/${id}/revisions`);
	return routes.flatMap((route) => [`/wp-json${route}`, `/?rest_route=${route}`]);
}

/** Main-query listings that name the post type as an array. */
function arrayListings(year) {
	const base = '/?post_type[]=soli_mededeling';
	return {
		listing: base,
		feed: `${base}&feed=rss2`,
		search: `${base}&s=Geheime`,
		date: `${base}&year=${year}`,
		mixed: `${base}&post_type[]=post`,
	};
}

function oembedUrl(baseURL, target) {
	return `/wp-json/oembed/1.0/embed?url=${encodeURIComponent(baseURL + target)}`;
}

async function withNonce(page) {
	return { headers: { 'X-WP-Nonce': await getRestNonce(page) } };
}

async function expectHidden(response, status) {
	expect(response.status(), response.url()).toBe(status);
	const body = await response.text();
	expect(body, response.url()).not.toContain(TITLE);
	expect(body, response.url()).not.toContain(fixtures.mededelingSlug);
}

test('/wp-json reaches WordPress, so the REST assertions below are real', async ({ page }) => {
	const response = await page.request.get('/wp-json/');
	expect(response.status()).toBe(200);
	expect((await response.json()).namespaces).toContain('wp/v2');
});

test.describe('visitors who are not logged in', () => {
	test('get a 403 from every spelling of the REST routes', async ({ page }) => {
		for (const url of restRoutes(fixtures.mededelingId)) {
			await expectHidden(await page.request.get(url), 403);
		}
	});

	test('get a 403 when the post type is requested as an array', async ({ page }) => {
		for (const url of Object.values(arrayListings(fixtures.year))) {
			await expectHidden(await page.request.get(url), 403);
		}
	});

	test('get nothing from oEmbed', async ({ page, baseURL }) => {
		const targets = [`/?p=${fixtures.mededelingId}`, new URL(fixtures.mededelingUrl).pathname];
		for (const target of targets) {
			await expectHidden(await page.request.get(oembedUrl(baseURL, target)), 404);
		}
	});

	test('do not see attachments of a mededeling through REST', async ({ page }) => {
		const byParent = await page.request.get(
			`/wp-json/wp/v2/media?parent=${fixtures.mededelingId}`
		);
		expect(byParent.status()).toBe(200);
		expect(await byParent.json()).toEqual([]);

		const all = await page.request.get('/wp-json/wp/v2/media?per_page=100');
		expect(all.status()).toBe(200);
		expect(await all.text()).not.toContain(ATTACHMENT_FILE);

		for (const route of [`/wp-json/wp/v2/media/`, `/?rest_route=/wp/v2/Media/`]) {
			const single = await page.request.get(route + fixtures.attachmentId);
			expect(single.status(), route).toBe(403);
			expect(await single.text()).not.toContain(ATTACHMENT_FILE);
		}
	});

	test('are not redirected from ?p=<id> to the slug', async ({ page }) => {
		const response = await page.request.get(`/?p=${fixtures.mededelingId}`, {
			maxRedirects: 0,
		});
		expect(response.status()).toBe(404);
		expect(response.headers().location).toBeUndefined();
	});

	test('are not redirected from a guessed slug prefix to the full slug', async ({ page }) => {
		const prefix = fixtures.mededelingSlug.slice(0, 12);
		const response = await page.request.get(`/?name=${prefix}`, { maxRedirects: 0 });
		expect(response.headers().location || '').not.toContain(fixtures.mededelingSlug);
	});

	test('get an empty query through admin-ajax.php', async ({ page }) => {
		const response = await page.request.get(
			'/wp-admin/admin-ajax.php?action=soli_mededelingen_probe'
		);
		expect(response.status()).toBe(200);
		expect(await response.json()).toEqual([]);
	});
});

test.describe('logged-in users whose role lacks read_soli_mededelingen', () => {
	test.beforeEach(async ({ page }) => {
		await loginAs(page, 'buitenstaander');
	});

	test('get a 403 on the single page and the archive', async ({ page }) => {
		await expectHidden(await page.request.get(fixtures.mededelingUrl), 403);
		await expectHidden(await page.request.get('/?post_type=soli_mededeling'), 403);
		await expectHidden(await page.request.get(arrayListings(fixtures.year).listing), 403);
	});

	test('get a 403 from REST, with a nonce', async ({ page }) => {
		const options = await withNonce(page);
		for (const url of restRoutes(fixtures.mededelingId)) {
			await expectHidden(await page.request.get(url, options), 403);
		}
	});

	test('see nothing in a query loop, site search or admin-ajax.php', async ({ page }) => {
		await page.goto(fixtures.pageUrl);
		await expect(page.locator('body')).toContainText('Mededelingen overzicht');
		await expect(page.locator('body')).not.toContainText(TITLE);

		await page.goto('/?s=Geheime+mededeling');
		await expect(page.locator('body')).not.toContainText(TITLE);

		const probe = await page.request.get(
			'/wp-admin/admin-ajax.php?action=soli_mededelingen_probe'
		);
		expect(await probe.json()).toEqual([]);
	});

	test('do not see attachments of a mededeling through REST', async ({ page }) => {
		const options = await withNonce(page);
		const byParent = await page.request.get(
			`/wp-json/wp/v2/media?parent=${fixtures.mededelingId}`,
			options
		);
		expect(await byParent.json()).toEqual([]);

		const single = await page.request.get(
			`/wp-json/wp/v2/media/${fixtures.attachmentId}`,
			options
		);
		expect(single.status()).toBe(403);
	});
});

test.describe('members (subscriber role)', () => {
	test.beforeEach(async ({ page }) => {
		await loginAs(page, 'lid');
	});

	test('can read the single page', async ({ page }) => {
		const response = await page.goto(fixtures.mededelingUrl);
		expect(response.status()).toBe(200);
		await expect(page.locator('body')).toContainText(TITLE);
	});

	test('can read every spelling of the REST routes', async ({ page }) => {
		const options = await withNonce(page);
		const id = fixtures.mededelingId;
		const urls = restRoutes(id).filter((url) => !url.endsWith('/revisions'));
		for (const url of urls) {
			const response = await page.request.get(url, options);
			expect(response.status(), url).toBe(200);
			expect(await response.text(), url).toContain(TITLE);
		}
	});

	test('see the listings that name the post type as an array', async ({ page }) => {
		for (const url of Object.values(arrayListings(fixtures.year))) {
			const response = await page.request.get(url);
			expect(response.status(), url).toBe(200);
			expect(await response.text(), url).toContain(TITLE);
		}
	});

	test('get nothing from oEmbed either, the post type is not embeddable', async ({
		page,
		baseURL,
	}) => {
		const options = await withNonce(page);
		const response = await page.request.get(
			oembedUrl(baseURL, `/?p=${fixtures.mededelingId}`),
			options
		);
		await expectHidden(response, 404);
	});

	test('see attachments of a mededeling through REST', async ({ page }) => {
		const options = await withNonce(page);
		const byParent = await page.request.get(
			`/wp-json/wp/v2/media?parent=${fixtures.mededelingId}`,
			options
		);
		expect((await byParent.json()).map((media) => media.id)).toContain(fixtures.attachmentId);

		const single = await page.request.get(
			`/wp-json/wp/v2/media/${fixtures.attachmentId}`,
			options
		);
		expect(single.status()).toBe(200);
	});

	test('are redirected from ?p=<id> to the mededeling', async ({ page }) => {
		const response = await page.goto(`/?p=${fixtures.mededelingId}`);
		expect(response.status()).toBe(200);
		expect(page.url()).toContain(fixtures.mededelingSlug);
		await expect(page.locator('body')).toContainText(TITLE);
	});

	test('get results through admin-ajax.php', async ({ page }) => {
		const probe = await page.request.get(
			'/wp-admin/admin-ajax.php?action=soli_mededelingen_probe'
		);
		expect(await probe.json()).toContain(TITLE);
	});

	test('cannot create a mededeling', async ({ page }) => {
		const response = await page.request.post('/?rest_route=/wp/v2/mededelingen', {
			...(await withNonce(page)),
			data: { title: 'Door een lid', status: 'draft' },
		});
		expect(response.status()).toBe(403);
	});
});

test.describe('editing capabilities', () => {
	test('an author can read but not create a mededeling', async ({ page }) => {
		await loginAs(page, 'auteur');
		const options = await withNonce(page);

		const read = await page.request.get(
			`/?rest_route=/wp/v2/mededelingen/${fixtures.mededelingId}`,
			options
		);
		expect(read.status()).toBe(200);

		const create = await page.request.post('/?rest_route=/wp/v2/mededelingen', {
			...options,
			data: { title: 'Door een auteur', status: 'publish' },
		});
		expect(create.status()).toBe(403);
	});

	test('an administrator can create and delete a mededeling', async ({ page }) => {
		await loginAs(page, 'admin');
		const options = await withNonce(page);

		const create = await page.request.post('/?rest_route=/wp/v2/mededelingen', {
			...options,
			data: { title: 'Tijdelijke mededeling', status: 'publish' },
		});
		expect(create.status()).toBe(201);

		const { id } = await create.json();
		const remove = await page.request.delete(`/?rest_route=/wp/v2/mededelingen/${id}`, {
			...options,
			data: { force: true },
		});
		expect(remove.status()).toBe(200);
	});
});
