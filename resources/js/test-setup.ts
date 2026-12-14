import '@testing-library/jest-dom/vitest';

// jsdom no implementa `scrollIntoView` (el editor de landings lo usa al mover un bloque con el teclado).
if (typeof Element.prototype.scrollIntoView !== 'function') {
    Element.prototype.scrollIntoView = () => undefined;
}
