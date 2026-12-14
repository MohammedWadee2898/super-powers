import { usePage } from '@inertiajs/react';
import defaults from '../../brand/default.json' with { type: 'json' };

/** The adopted install's shipped name and logo, in the shape the server shares them (app/Support/Branding/Brand.php forPage). */
const DEFAULT_BRAND = {
    name: defaults.name,
    nameEnglish: defaults.nameEnglish,
    logo: defaults.logo,
    printColor: '#14213D',
};

/**
 * The company the app works for (app/Support/Branding/Brand.php): its
 * `name`, `nameEnglish` and `logo`, with `printColor`, Super Powers' fixed
 * colour for the lines on a printout. The rest of the look is Super Powers'
 * own. Drawn outside an Inertia page (a sheet rendered on its own), the
 * shipped name and logo.
 */
export function useBrand() {
    try {
        return usePage().props.brand ?? DEFAULT_BRAND;
    } catch {
        return DEFAULT_BRAND;
    }
}
