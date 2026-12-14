import { describe, expect, it } from 'vitest';

import { deviceClasses, deviceKey, resolveDevices } from '@/lib/landing-device';

const TABLES = {
    base: { a: 'a-base', b: 'b-base' },
    tablet: { a: 'a-md', b: 'b-md' },
    desktop: { a: 'a-lg', b: 'b-lg' },
};

describe('landing device values (plan 038, F4)', () => {
    it('CA-038-9: inherit keeps the desktop value on tablet and mobile', () => {
        expect(resolveDevices('a', 'inherit', 'inherit')).toEqual({ desktop: 'a', tablet: 'a', mobile: 'a' });
        expect(resolveDevices('a', undefined, undefined)).toEqual({ desktop: 'a', tablet: 'a', mobile: 'a' });
    });

    it('CA-038-9: a tablet value does not change desktop or mobile', () => {
        expect(resolveDevices('a', 'b', 'inherit')).toEqual({ desktop: 'a', tablet: 'b', mobile: 'a' });
    });

    it('CA-038-9: the classes are mobile-first and only repeat when the value changes', () => {
        expect(deviceClasses(resolveDevices('a', 'inherit', 'inherit'), TABLES)).toBe('a-base');
        expect(deviceClasses(resolveDevices('a', 'b', 'inherit'), TABLES)).toBe('a-base b-md a-lg');
        expect(deviceClasses(resolveDevices('a', 'inherit', 'b'), TABLES)).toBe('b-base a-md');
        expect(deviceClasses(resolveDevices('b', 'inherit', 'inherit'), TABLES)).toBe('b-base');
    });

    it('CA-038-38: the field edited for each device', () => {
        expect(deviceKey('align', 'desktop')).toBe('align');
        expect(deviceKey('align', 'tablet')).toBe('alignTablet');
        expect(deviceKey('size', 'mobile')).toBe('sizeMobile');
    });
});
