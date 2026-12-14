import type { Viewport } from '@/components/molecules/ViewportFrame';
import type { Inheritable } from '@/types/landing';

/** Los tres valores de un ajuste por dispositivo (plan 038, F4), ya sin «heredar». */
export interface DeviceValues<Value extends string> {
    mobile: Value;
    tablet: Value;
    desktop: Value;
}

/** Las clases de Tailwind de un ajuste por dispositivo: base (móvil), de `md` a `lg` (tableta) y desde `lg` (escritorio). */
export interface DeviceClassTables<Value extends string> {
    base: Record<Value, string>;
    tablet: Record<Value, string>;
    desktop: Record<Value, string>;
}

/**
 * Resuelve un ajuste por dispositivo: escritorio manda y tableta o móvil lo heredan salvo que tengan un valor propio. `inherit`
 * (o un valor que ya no existe) deja el de escritorio.
 */
export function resolveDevices<Value extends string>(
    desktop: Value,
    tablet: Inheritable<Value> | undefined,
    mobile: Inheritable<Value> | undefined,
): DeviceValues<Value> {
    return {
        desktop,
        tablet: tablet === undefined || tablet === 'inherit' ? desktop : tablet,
        mobile: mobile === undefined || mobile === 'inherit' ? desktop : mobile,
    };
}

/**
 * Las clases que aplican esos valores con diseño mobile-first: siempre la de móvil, y la de tableta o escritorio solo cuando cambian
 * respecto del tramo anterior (sin clases repetidas). Las tablas son cadenas completas para que Tailwind las encuentre.
 */
export function deviceClasses<Value extends string>(values: DeviceValues<Value>, tables: DeviceClassTables<Value>): string {
    const classes = [tables.base[values.mobile]];

    if (values.tablet !== values.mobile) {
        classes.push(tables.tablet[values.tablet]);
    }

    if (values.desktop !== values.tablet) {
        classes.push(tables.desktop[values.desktop]);
    }

    return classes.join(' ');
}

/** El campo del borrador que se edita para un dispositivo: `align` en escritorio, `alignTablet` y `alignMobile` en los otros. */
export function deviceKey<Base extends string>(base: Base, viewport: Viewport): Base | `${Base}Tablet` | `${Base}Mobile` {
    if (viewport === 'tablet') {
        return `${base}Tablet`;
    }

    return viewport === 'mobile' ? `${base}Mobile` : base;
}

/**
 * El bloque con el valor cambiado para ese dispositivo (`align`, `alignTablet` o `alignMobile`). En escritorio no hay «heredar»:
 * ese valor se ignora y el bloque queda igual.
 */
export function withDeviceValue<Block extends object>(block: Block, base: string, viewport: Viewport, value: string): Block {
    if (viewport === 'desktop' && value === 'inherit') {
        return block;
    }

    return Object.assign({}, block, { [deviceKey(base, viewport)]: value });
}
