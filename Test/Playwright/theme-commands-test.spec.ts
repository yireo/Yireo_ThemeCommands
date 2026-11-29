import {test, LUMA_THEME} from '@yireo-themecommands/theme-commands';
import {defineThemeCommandsTests} from '@yireo-themecommands/theme-commands-tests';

/**
 * Runs the bin/magento theme:* commands and checks the result in the Luma storefront
 *
 * See theme-commands-hyva-test.spec.ts for Hyva
 */
test.describe('Theme commands (Luma)', function () {
    defineThemeCommandsTests(LUMA_THEME);
});
