import {test, expect, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export type ThemeData = {
    id: string | number;
    name: string;
    path: string;
    area: string;
    type: string;
    parentId: string | number | null;
    active: boolean;
};

const magentoRoot = () => process.env.MAGENTO_ROOT || '/tmp/magento';

/**
 * Run bin/magento: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
export function runMagento(args: string[]): { status: number, output: string } {
    const phpContainer = (process.env.PHP_CONTAINER ?? '').trim();
    const phpArgs = ['-d', 'memory_limit=-1', magentoRoot() + '/bin/magento', ...args, '--no-ansi'];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot(), phpContainer, 'php', ...phpArgs], {encoding: 'utf8'})
        : spawnSync('php', phpArgs, {encoding: 'utf8', cwd: magentoRoot()});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, output: (result.stdout ?? '') + (result.stderr ?? '')};
}

export function runMagentoSuccessfully(args: string[]): string {
    const result = runMagento(args);
    expect(result.status, `bin/magento ${args.join(' ')}: ${result.output}`).toBe(0);

    return result.output;
}

export function listThemes(): ThemeData[] {
    const output = runMagentoSuccessfully(['theme:list', '--json']);
    const json = output.slice(output.indexOf('['));
    try {
        return JSON.parse(json);
    } catch (error) {
        throw new Error(`theme:list --json returned no JSON: ${output.slice(0, 500)}`);
    }
}

export function findTheme(themePath: string): ThemeData | undefined {
    return listThemes().find(theme => theme.path === themePath && theme.area === 'frontend');
}

export function skipWhenThemeIsMissing(themePath: string) {
    test.skip(!findTheme(themePath), `Theme "${themePath}" is not installed`);
}

export function getDefaultThemePath(): string | null {
    const result = runMagento(['config:show', 'design/theme/theme_id']);
    const themeId = result.status === 0 ? result.output.trim() : '';
    if (!themeId) {
        return null;
    }

    return listThemes().find(theme => String(theme.id) === themeId)?.path ?? null;
}

export function changeTheme(themePath: string, args: string[] = []) {
    runMagentoSuccessfully(['theme:change', themePath, ...args, '-n']);
}

export async function openHomepage(page: Page): Promise<string> {
    const response = await page.goto('/');
    expect(response?.status(), 'Homepage response status').toBe(200);

    return await page.content();
}

export async function expectThemeOnHomepage(page: Page, themePath: string) {
    const html = await openHomepage(page);
    expect(html, `Homepage uses static files of ${themePath}`).toContain(`/frontend/${themePath}/`);

    if (themePath === HYVA_THEME) {
        expect(html, 'Hyva does not load RequireJS').not.toContain('requirejs/require');
        return;
    }

    expect(html, 'Luma loads RequireJS').toContain('requirejs/require');
}
