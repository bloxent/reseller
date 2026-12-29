/** The same count as php/Palette.php, for the preview while somebody chooses. tests/palette.test.ts compares the two. */
export type Colours = Record<'background' | 'surface' | 'raised' | 'menu' | 'line' | 'text' | 'quiet' | 'console' | 'main' | 'on' | 'mark' | 'said', string>;

const two = (value: number) => Math.floor(Math.max(0, Math.min(255, value)) + 0.5).toString(16).padStart(2, '0');
const parts = (hex: string) => [1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16)) as [number, number, number];

function light(hex: string): number {
    const [r, g, b] = parts(hex).map((one) => (one / 255 <= 0.04045 ? one / 255 / 12.92 : ((one / 255 + 0.055) / 1.055) ** 2.4)) as [number, number, number];
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}
export function contrast(a: string, b: string): number {
    const [x, y] = [light(a), light(b)];
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
}
function readable(colour: string, on: string, need: number): string {
    const to = light(on) > 0.18 ? 0 : 255;
    let now = colour;
    for (let step = 0; step < 20 && contrast(now, on) < need; step++) now = `#${parts(now).map((one) => two(one + (to - one) * 0.12)).join('')}`;
    return contrast(now, on) < need ? (to === 0 ? '#000000' : '#ffffff') : now;
}
function hsl(hex: string): [number, number] {
    const [r, g, b] = parts(hex).map((one) => one / 255) as [number, number, number];
    const [most, least] = [Math.max(r, g, b), Math.min(r, g, b)];
    const far = most - least;
    if (far < 0.00001) return [0, 0];
    const hue = most === r ? ((g - b) / far + 6) % 6 : most === g ? (b - r) / far + 2 : (r - g) / far + 4;
    return [hue * 60, far / (1 - Math.abs(most + least - 1))];
}
function hex(hue: number, much: number, bright: number): string {
    const far = much * Math.min(bright, 1 - bright);
    const part = (n: number) => {
        const k = (n + hue / 30) % 12;
        return bright - far * Math.max(-1, Math.min(k - 3, 9 - k, 1));
    };
    return `#${two(part(0) * 255)}${two(part(8) * 255)}${two(part(4) * 255)}`;
}

/** What is written on a colour. Between the two there are a few on which only real black can be read. */
function written(colour: string): string {
    const on = contrast('#161616', colour) >= contrast('#ffffff', colour) ? '#161616' : '#ffffff';
    return contrast(on, colour) >= 4.5 ? on : '#000000';
}

export function palette(colour: string, ground: string): Record<'light' | 'dark', Colours> {
    const [hue, much] = hsl(ground);
    const few = Math.min(much, 0.4);
    const rest = (surface: string) => ({ main: colour, on: written(colour), mark: readable(colour, surface, 4.5), said: '#e8e8ea' });
    const dark = { background: hex(hue, few, 0.11), surface: hex(hue, few, 0.15), raised: hex(hue, few, 0.2), menu: hex(hue, few, 0.085), line: hex(hue, few * 0.8, 0.29), text: hex(hue, few * 0.5, 0.93), quiet: hex(hue, few * 0.5, 0.72), console: hex(hue, few, 0.065) };
    const bright = { background: hex(hue, few, 0.93), surface: hex(hue, few, 0.985), raised: hex(hue, few, 0.955), menu: hex(hue, few, 0.895), line: hex(hue, few * 0.8, 0.77), text: hex(hue, few, 0.13), quiet: hex(hue, few * 0.6, 0.35), console: hex(hue, few, 0.13) };
    return { light: { ...bright, ...rest(bright.surface) }, dark: { ...dark, ...rest(dark.surface) } };
}
