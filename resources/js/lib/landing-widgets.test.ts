import { readFileSync } from 'node:fs';
import { join } from 'node:path';

import { LANDING_ICON_NAMES } from '@/lib/landing-widgets';

describe('landing widgets', () => {
    it('CA-038-43: the icon set of the Icono widget is the same on the server and in the editor', () => {
        const php = readFileSync(join(process.cwd(), 'app/Support/Landings/LandingBlockRules.php'), 'utf8');
        const match = /public const ICONS = \[([^\]]*)\]/.exec(php);
        const server = (match?.[1] ?? '').split(',').map((item) => item.trim().replace(/'/g, ''));

        expect([...LANDING_ICON_NAMES]).toEqual(server);
    });
});
