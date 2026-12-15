// A small QR code encoder (ISO/IEC 18004) for the authenticator set-up (D-120). It runs in the browser, so the
// secret never goes to another service. Byte mode, error correction L, versions 5 to 9 (up to 230 bytes), mask 0:
// enough for an otpauth:// address, and no dependency.

// version → [error correction codewords per block, blocks, data codewords per block, alignment positions]
const VERSIONS = {
    5: [26, 1, 108, [6, 30]],
    6: [18, 2, 68, [6, 34]],
    7: [20, 2, 78, [6, 22, 38]],
    8: [24, 2, 97, [6, 24, 42]],
    9: [30, 2, 116, [6, 26, 46]],
};

// Arithmetic in GF(256), polynomial 0x11d.
const EXP = new Uint8Array(512);
const LOG = new Uint8Array(256);
for (let i = 0, x = 1; i < 255; i += 1) {
    EXP[i] = x;
    EXP[i + 255] = x;
    LOG[x] = i;
    x = (x << 1) ^ (x & 0x80 ? 0x11d : 0);
}
const multiply = (a, b) => (a && b ? EXP[LOG[a] + LOG[b]] : 0);

function errorCodewords(data, degree) {
    let generator = [1];
    for (let i = 0; i < degree; i += 1) {
        const next = new Array(generator.length + 1).fill(0);
        generator.forEach((c, j) => {
            next[j] ^= c;
            next[j + 1] ^= multiply(c, EXP[i]);
        });
        generator = next;
    }
    const rest = [...data, ...new Array(degree).fill(0)];
    for (let i = 0; i < data.length; i += 1) {
        const factor = rest[i];
        if (factor) generator.forEach((c, j) => { rest[i + j] ^= multiply(c, factor); });
    }
    return rest.slice(data.length);
}

function codewords(bytes, [degree, blocks, size]) {
    const bits = [0, 1, 0, 0]; // byte mode
    const push = (value, length) => { for (let i = length - 1; i >= 0; i -= 1) bits.push((value >> i) & 1); };
    push(bytes.length, 8);
    bytes.forEach((b) => push(b, 8));
    const capacity = blocks * size * 8;
    for (let i = 0; i < 4 && bits.length < capacity; i += 1) bits.push(0);
    while (bits.length % 8) bits.push(0);
    const data = [];
    for (let i = 0; i < bits.length; i += 8) data.push(parseInt(bits.slice(i, i + 8).join(''), 2));
    for (let pad = 0xec; data.length < blocks * size; pad ^= 0xec ^ 0x11) data.push(pad);

    const groups = Array.from({ length: blocks }, (_, b) => data.slice(b * size, (b + 1) * size));
    const checks = groups.map((g) => errorCodewords(g, degree));
    const out = [];
    for (let i = 0; i < size; i += 1) groups.forEach((g) => out.push(g[i]));
    for (let i = 0; i < degree; i += 1) checks.forEach((c) => out.push(c[i]));
    return out;
}

/** The remainder of value·x^shift by the polynomial, appended to value (format and version information). */
function bch(value, shift, polynomial) {
    let rest = value << shift;
    const top = 31 - Math.clz32(polynomial);
    while (rest && 31 - Math.clz32(rest) >= top) rest ^= polynomial << (31 - Math.clz32(rest) - top);
    return (value << shift) | rest;
}

/** @returns {boolean[][]} the modules, true = dark, without the quiet zone */
export function qrMatrix(text) {
    const bytes = [...new TextEncoder().encode(text)];
    const version = Object.keys(VERSIONS).map(Number).find((v) => VERSIONS[v][1] * VERSIONS[v][2] - 2 >= bytes.length);
    if (!version) throw new Error('Too long for this QR code.');
    const spec = VERSIONS[version];
    const n = 17 + 4 * version;
    const dark = Array.from({ length: n }, () => new Array(n).fill(null));
    const set = (r, c, value) => { if (r >= 0 && c >= 0 && r < n && c < n) dark[r][c] = Boolean(value); };

    // Finder patterns with their separators.
    [[0, 0], [0, n - 7], [n - 7, 0]].forEach(([r0, c0]) => {
        for (let r = -1; r <= 7; r += 1) {
            for (let c = -1; c <= 7; c += 1) {
                const ring = Math.max(Math.abs(r - 3), Math.abs(c - 3));
                set(r0 + r, c0 + c, ring !== 2 && ring !== 4);
            }
        }
    });
    // Alignment patterns, except where a finder is.
    spec[3].forEach((r0) => spec[3].forEach((c0) => {
        if (dark[r0][c0] !== null) return;
        for (let r = -2; r <= 2; r += 1) for (let c = -2; c <= 2; c += 1) set(r0 + r, c0 + c, Math.max(Math.abs(r), Math.abs(c)) !== 1);
    }));
    // Timing patterns.
    for (let i = 8; i < n - 8; i += 1) {
        dark[6][i] = i % 2 === 0;
        dark[i][6] = i % 2 === 0;
    }
    // Format information: level L (01), mask 0.
    const format = bch(0b01000, 10, 0b10100110111) ^ 0b101010000010010;
    for (let i = 0; i < 15; i += 1) {
        const bit = (format >> i) & 1;
        if (i < 6) set(i, 8, bit); else if (i < 8) set(i + 1, 8, bit); else set(n - 15 + i, 8, bit);
        if (i < 8) set(8, n - 1 - i, bit); else if (i < 9) set(8, 7, bit); else set(8, 14 - i, bit);
    }
    set(n - 8, 8, true);
    // Version information, from version 7.
    if (version >= 7) {
        const info = bch(version, 12, 0b1111100100101);
        for (let i = 0; i < 18; i += 1) {
            const bit = (info >> i) & 1;
            set(Math.floor(i / 3), (i % 3) + n - 11, bit);
            set((i % 3) + n - 11, Math.floor(i / 3), bit);
        }
    }
    // Data: two columns at a time from the right, up and down, skipping the timing column.
    const stream = codewords(bytes, spec).flatMap((b) => [7, 6, 5, 4, 3, 2, 1, 0].map((i) => (b >> i) & 1));
    let at = 0;
    let up = true;
    for (let right = n - 1; right > 0; right -= 2) {
        if (right === 6) right = 5;
        for (let i = 0; i < n; i += 1) {
            const r = up ? n - 1 - i : i;
            [right, right - 1].forEach((c) => {
                if (dark[r][c] !== null) return;
                dark[r][c] = Boolean((stream[at] || 0) ^ ((r + c) % 2 === 0 ? 1 : 0));
                at += 1;
            });
        }
        up = !up;
    }
    return dark;
}

/** An <svg> QR code, always dark on white so cameras can read it in both themes. */
export function qrSvg(text, label) {
    const matrix = qrMatrix(text);
    const size = matrix.length + 8; // quiet zone of 4 modules
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', `0 0 ${size} ${size}`);
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', label);
    svg.setAttribute('shape-rendering', 'crispEdges');
    const background = document.createElementNS(ns, 'rect');
    background.setAttribute('width', String(size));
    background.setAttribute('height', String(size));
    background.setAttribute('fill', '#ffffff');
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('fill', '#000000');
    path.setAttribute('d', matrix.flatMap((row, r) => row.map((on, c) => (on ? `M${c + 4} ${r + 4}h1v1h-1z` : ''))).join(''));
    svg.append(background, path);
    return svg;
}
