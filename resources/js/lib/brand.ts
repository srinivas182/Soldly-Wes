/** Relative luminance of a #RRGGBB colour (WCAG 2.2 definition). */
export function luminance(hex: string): number {
    const m = /^#?([0-9a-f]{6})$/i.exec(hex.trim());
    if (!m) {
        return 0;
    }
    const n = parseInt(m[1], 16);
    const channels = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map((c) => {
        const v = c / 255;
        return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

export function contrastRatio(a: string, b: string): number {
    const [l1, l2] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (l1 + 0.05) / (l2 + 0.05);
}

/**
 * Text colour for a button or band in an agency's brand colour: white when it meets 4.5:1,
 * otherwise near-black, so every storefront stays readable (WCAG 2.2 AA).
 */
export function readableTextOn(background: string): string {
    return contrastRatio(background, '#ffffff') >= 4.5 ? '#ffffff' : '#10241f';
}

/** The same darkening as Colours::accessible on the server, for the live preview. */
export function accessibleShade(hex: string): string {
    let rgb = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
    let out = hex.toUpperCase();
    for (let step = 0; step < 40 && contrastRatio(out, '#ffffff') < 4.5; step++) {
        rgb = rgb.map((c) => Math.floor(c * 0.92));
        out = `#${rgb.map((c) => c.toString(16).padStart(2, '0')).join('')}`.toUpperCase();
    }
    return out;
}
