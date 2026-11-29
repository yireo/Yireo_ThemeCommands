import {test, HYVA_THEME} from '@yireo-themecommands/theme-commands';
import {defineThemeCommandsTests} from '@yireo-themecommands/theme-commands-tests';

/**
 * Runs the bin/magento theme:* commands and checks the result in the Hyva storefront
 *
 * See theme-commands-test.spec.ts for Luma
 */
test.describe('Theme commands (Hyva)', function () {
    defineThemeCommandsTests(HYVA_THEME);
});
