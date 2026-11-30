import { mkdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { pathToFileURL } from 'node:url';

const playwright = process.env.LAUDA_PILOT_PLAYWRIGHT_CORE ??
    join(dirname(process.execPath), '../lib/node_modules/@playwright/cli/node_modules/playwright-core/index.mjs');
const { chromium } = await import(pathToFileURL(playwright).href);
const configPath = process.argv[2];
const fixture = JSON.parse(readFileSync(configPath, 'utf8'));
const screenshots = process.env.LAUDA_SOCIAL_PILOT_SCREENSHOTS ?? dirname(configPath);
mkdirSync(screenshots, { recursive: true });
const [name, encodedCookie] = fixture.session.cookie.split('=', 2);
const browser = await chromium.launch({ headless: true });
try {
    const context = await browser.newContext({ ignoreHTTPSErrors: true });
    await context.addCookies([{ name, value: decodeURIComponent(encodedCookie), url: new URL(fixture.location).origin }]);
    const page = await context.newPage();
    const pageErrors = [];
    page.on('pageerror', error => pageErrors.push(error.message));
    await page.goto(fixture.location, { waitUntil: 'domcontentloaded' });
    await page.waitForURL(fixture.drafts);
    await page.getByRole('heading', { name: 'Borradores de Social' }).waitFor();
    await page.getByRole('link', { name: 'Volver al portal de LAUDA' }).waitFor();
    if (await page.getByRole('link', { name: 'Publicaciones', exact: true }).count()) throw new Error('Personal publishing navigation in a managed company');
    await page.getByText('borrador B', { exact: true }).waitFor();
    if (await page.getByText('borrador A', { exact: true }).count()) throw new Error('Draft from another company');
    await page.getByLabel('Contenido').fill('Borrador desde navegador');
    await page.getByRole('button', { name: 'Guardar borrador' }).click();
    await page.getByText('Borrador desde navegador', { exact: true }).waitFor();
    for (const [view, width, height] of [['desktop', 1365, 900], ['mobile', 390, 844]]) {
        await page.setViewportSize({ width, height });
        await page.screenshot({ path: join(screenshots, view + '.png'), fullPage: true });
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Horizontal overflow on ' + view);
    }
    if (pageErrors.length) throw new Error(pageErrors.join('\n'));
    console.log('Playwright: apertura desde LAUDA, formulario y aislamiento verificados en escritorio y móvil.');
} finally {
    await browser.close();
}
