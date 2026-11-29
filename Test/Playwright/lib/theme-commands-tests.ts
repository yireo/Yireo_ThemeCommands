import {
    test,
    expect,
    HYVA_THEME,
    LUMA_THEME,
    changeTheme,
    expectThemeOnHomepage,
    findTheme,
    getDefaultThemePath,
    runMagento,
    runMagentoSuccessfully,
    skipWhenThemeIsMissing,
} from './theme-commands';

/**
 * Scenarios shared by the Luma and Hyva spec files
 */
export function defineThemeCommandsTests(themePath: string) {
    let originalThemePath: string | null = null;

    test.describe.configure({mode: 'serial'});

    test.beforeAll(function () {
        originalThemePath = getDefaultThemePath();
    });

    test.beforeEach(function () {
        skipWhenThemeIsMissing(themePath);
    });

    test.afterAll(function () {
        changeTheme(originalThemePath ?? LUMA_THEME, ['--reset']);
    });

    test('theme:change for the default scope switches the storefront theme', async function ({page}) {
        changeTheme(themePath, ['--reset']);

        await expectThemeOnHomepage(page, themePath);
    });

    test('theme:change for a store view switches the storefront theme', async function ({page}) {
        const otherTheme = themePath === HYVA_THEME ? LUMA_THEME : HYVA_THEME;
        if (findTheme(otherTheme)) {
            changeTheme(otherTheme, ['--reset']);
        }

        changeTheme(themePath, ['stores', 'default']);

        await expectThemeOnHomepage(page, themePath);
        expect(runMagentoSuccessfully(['theme:design_config'])).toMatch(
            new RegExp(`\\|\\s*${themePath.replace('/', '\\/')}\\s*\\|\\s*\\d+\\s*\\|\\s*x\\s*\\|`)
        );
    });

    test('theme:list marks the theme of the storefront as active', async function () {
        changeTheme(themePath, ['--reset']);

        const theme = findTheme(themePath);
        expect(theme?.active).toBe(true);
        expect(theme?.type).toBe(themePath === HYVA_THEME ? 'hyva' : 'luma');
    });

    test('theme:path shows the folder of the theme', async function () {
        const path = runMagentoSuccessfully(['theme:path', themePath]).trim();

        expect(path).toMatch(/^\/.+/);
        expect(runMagento(['theme:path', 'Foo/unknown']).status).not.toBe(0);
    });

    test('theme:change with an invalid theme keeps the storefront theme', async function ({page}) {
        changeTheme(themePath, ['--reset']);

        const result = runMagento(['theme:change', 'Foo/unknown', '-n']);

        expect(result.status).not.toBe(0);
        expect(result.output).toContain('Not a valid theme: Foo/unknown');
        await expectThemeOnHomepage(page, themePath);
    });
}
